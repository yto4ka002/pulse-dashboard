use super::*;
use reqwest::blocking::{Client, Response as Reply};
use std::sync::Mutex;
static SYNC: Mutex<()> = Mutex::new(());
pub fn client() -> Result<Client> {
    Ok(Client::builder()
        .user_agent("Pulse-dashboard")
        .redirect(reqwest::redirect::Policy::none())
        .connect_timeout(Duration::from_secs(6))
        .timeout(Duration::from_secs(20))
        .build()?)
}
fn get(c: &Client, key: &str, path: &str) -> Result<Reply> {
    let mut q = c.get(format!("https://api.github.com/{path}"));
    if !key.is_empty() {
        q = q.bearer_auth(key);
    }
    Ok(q.send()?)
}
fn checked(r: Reply) -> Result<V> {
    ensure!(r.status().is_success(), "github");
    Ok(r.json()?)
}
pub fn oauth(code: &str) -> Result<(String, String, String)> {
    let c = client()?;
    let data = checked(
        c.post("https://github.com/login/oauth/access_token")
            .header("Accept", "application/json")
            .form(&[
                ("client_id", env("GITHUB_CLIENT_ID")),
                ("client_secret", env("GITHUB_CLIENT_SECRET")),
                ("code", code.into()),
                ("redirect_uri", callback()),
            ])
            .send()?,
    )?;
    let token = data["access_token"]
        .as_str()
        .context("forbidden")?
        .to_owned();
    let user = checked(get(&c, &token, "user")?)?;
    let id = user["id"].as_u64().context("forbidden")?.to_string();
    Ok((
        id,
        user["login"].as_str().context("forbidden")?.into(),
        token,
    ))
}
pub fn slug_ok(slug: &str) -> bool {
    let valid = |s: &str| {
        !s.is_empty()
            && !matches!(s, "." | "..")
            && s.bytes()
                .all(|c| c.is_ascii_alphanumeric() || b"._-".contains(&c))
    };
    slug.split_once('/')
        .is_some_and(|(a, b)| valid(a) && valid(b))
}
pub fn personal(token: &str, q: &Fields) -> Result<V> {
    if token.is_empty() {
        return Ok(json!({"login":true}));
    }
    let page = field(q, "page").parse::<u32>().unwrap_or(1).max(1);
    let c = client()?;
    let r = get(
        &c,
        token,
        &format!("user/repos?sort=pushed&direction=desc&per_page=100&page={page}"),
    )?;
    if r.status() == 401 {
        return Ok(json!({"login":true}));
    }
    let next = r
        .headers()
        .get("link")
        .and_then(|v| v.to_str().ok())
        .is_some_and(|s| s.contains("rel=\"next\""));
    let repos = checked(r)?;
    let mut out = json!({"list":repos,"page":page,"next":next});
    if let Ok(id) = field(q, "repo").parse::<u64>() {
        let repo = out["list"]
            .as_array()
            .context("github")?
            .iter()
            .find(|r| r["id"] == id)
            .context("missing")?
            .clone();
        let slug = text(&repo, "full_name");
        ensure!(slug_ok(slug), "github");
        for (name, url) in [
            ("commits", "commits?per_page=10"),
            ("issues", "issues?per_page=10&sort=updated&state=open"),
        ] {
            let result = get(&c, token, &format!("repos/{slug}/{url}"))?;
            if result.status() == 409 && name == "commits" {
                out[name] = json!([]);
            } else if result.status().is_success() {
                out[name] = checked(result)?;
            } else {
                out["partial"] = json!(true);
            }
        }
        out["repo"] = repo;
    }
    Ok(out)
}
struct Api {
    http: Client,
    key: String,
    slug: String,
}
impl Api {
    fn load(&self, path: &str) -> Result<V> {
        let r = get(
            &self.http,
            &self.key,
            &format!("repos/{}/{path}", self.slug),
        )?;
        if r.status() == 409 && path.starts_with("commits?") {
            return Ok(json!([]));
        }
        checked(r)
    }
    fn pages(&self, path: &str, until: Option<&str>) -> Result<Vec<V>> {
        let mut all = vec![];
        let sep = if path.contains('?') { '&' } else { '?' };
        for n in 1..=10 {
            let data = self.load(&format!("{path}{sep}page={n}&per_page=100"))?;
            let list = data
                .get("workflow_runs")
                .unwrap_or(&data)
                .as_array()
                .context("github")?;
            for item in list {
                if until.is_some_and(|day| text(item, "updated_at") < day) {
                    return Ok(all);
                }
                all.push(item.clone());
            }
            if list.len() < 100 {
                return Ok(all);
            }
        }
        bail!("pagination limit")
    }
}
fn date(v: &V) -> Result<String> {
    Ok(
        chrono::DateTime::parse_from_rfc3339(v.as_str().context("date")?)?
            .with_timezone(&Utc)
            .format("%F %T")
            .to_string(),
    )
}
fn first_review(p: &V, reviews: &[V]) -> Result<Option<String>> {
    reviews
        .iter()
        .filter(|r| {
            !r["submitted_at"].is_null()
                && r["state"] != "PENDING"
                && r["user"]["id"] != p["user"]["id"]
        })
        .map(|r| date(&r["submitted_at"]))
        .collect::<Result<Vec<_>>>()
        .map(|v| v.into_iter().min())
}
fn snapshot(db: &mut Connection, api: &Api, id: i64) -> Result<()> {
    let since = (today() - Days::new(59)).to_string();
    let commits = api.pages(&format!("commits?since={since}T00:00:00Z"), None)?;
    let mut pulls = vec![];
    for state in ["open", "closed"] {
        for p in api.pages(
            &format!("pulls?state={state}&sort=updated&direction=desc"),
            (state == "closed").then_some(&since),
        )? {
            let n = p["number"].as_u64().context("number")?;
            let first = first_review(&p, &api.pages(&format!("pulls/{n}/reviews"), None)?)?;
            let waiting = state == "open" && p["draft"] != true && first.is_none();
            pulls.push((p, n, first, waiting));
        }
    }
    let mut runs = vec![];
    for run in api.pages("actions/runs", None)? {
        let n = run["id"].as_u64().context("id")?;
        let latest = run["run_attempt"].as_u64().unwrap_or(1);
        for attempt in (1..=latest).rev() {
            let item = if attempt == latest {
                run.clone()
            } else {
                api.load(&format!("actions/runs/{n}/attempts/{attempt}"))?
            };
            if matches!(text(&item, "conclusion"), "success" | "failure")
                && text(&item, "updated_at") >= since.as_str()
            {
                runs.push((n, attempt, item));
            }
        }
    }
    let tx = db.transaction()?;
    for t in ["git_commits", "pulls", "runs"] {
        tx.execute(&format!("DELETE FROM {t} WHERE project_id=?"), [id])?;
    }
    for c in commits {
        let info = &c["commit"];
        tx.execute("INSERT OR REPLACE INTO git_commits(project_id,sha,author,github_id,subject,committed_at) VALUES(?,?,?,?,?,?)",params![id,c["sha"].as_str().context("sha")?,c["author"]["login"].as_str().unwrap_or("Без аккаунта GitHub"),c["author"]["id"].as_u64(),text(info,"message").lines().next().unwrap_or("Без описания"),date(&info["committer"]["date"])?])?;
    }
    for (p, n, first, waiting) in pulls {
        tx.execute("INSERT OR REPLACE INTO pulls(project_id,number,title,author,waiting,opened,reviewed,merged) VALUES(?,?,?,?,?,?,?,?)",params![id,n,text(&p,"title"),text(&p["user"],"login"),waiting,date(&p["created_at"])?,first,if p["merged_at"].is_null(){None}else{Some(date(&p["merged_at"])?)}])?;
    }
    for (n, a, r) in runs {
        tx.execute("INSERT OR REPLACE INTO runs(project_id,run,attempt,workflow,result,finished) VALUES(?,?,?,?,?,?)",params![id,n,a,r["name"].as_str().unwrap_or("CI"),text(&r,"conclusion"),date(&r["updated_at"])?])?;
    }
    tx.execute(
        "UPDATE projects SET failed=0,synced_at=CURRENT_TIMESTAMP WHERE id=?",
        [id],
    )?;
    tx.commit()?;
    Ok(())
}
pub fn one(db: &mut Connection, slug: &str, token: &str) -> Result<()> {
    let api = Api {
        http: client()?,
        key: token.into(),
        slug: slug.into(),
    };
    if let Err(e) = snapshot(db, &api, 1) {
        db.execute("UPDATE projects SET failed=1 WHERE id=1", [])?;
        return Err(e);
    }
    Ok(())
}
pub fn refresh(db: &mut Connection) -> Result<()> {
    let _lock = SYNC.try_lock().map_err(|_| anyhow::anyhow!("busy"))?;
    ensure!(!demo(), "forbidden");
    let mut ok = true;
    for slug in projects() {
        if !slug_ok(&slug) || slug.starts_with("demo/") {
            ok = false;
            continue;
        }
        db.execute("INSERT OR IGNORE INTO projects(slug) VALUES(?)", [&slug])?;
        let id = db.query_row(
            "SELECT id FROM projects WHERE slug=? AND demo=0",
            [&slug],
            |r| r.get(0),
        )?;
        if snapshot(
            db,
            &Api {
                http: client()?,
                key: env("GITHUB_READ_TOKEN"),
                slug: slug.clone(),
            },
            id,
        )
        .is_err()
        {
            eprintln!("Не удалось обновить {slug}");
            db.execute("UPDATE projects SET failed=1 WHERE id=?", [id])?;
            ok = false;
        }
    }
    ensure!(ok, "github");
    Ok(())
}
#[test]
fn ignores_self_and_pending() {
    let pr = json!({"user":{"id":1}});
    let reviews = json!([{"user":{"id":1},"submitted_at":"2026-04-01T10:00:00Z"},{"state":"PENDING","submitted_at":"2026-04-01T11:00:00Z"},{"user":{"id":2},"submitted_at":"2026-04-01T12:00:00Z"}]);
    assert_eq!(
        first_review(&pr, reviews.as_array().unwrap())
            .unwrap()
            .unwrap(),
        "2026-04-01 12:00:00"
    );
    assert!(!slug_ok("../private"));
    assert!(!slug_ok("foo/bar?x"));
}
