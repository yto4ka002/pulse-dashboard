use super::*;
use base64::{Engine, engine::general_purpose::STANDARD};
use reqwest::blocking::Client;

fn api(token: &str, method: &str, path: &str, data: V) -> Result<V> {
    let c: Client = github::client()?;
    let mut req = c
        .request(method.parse()?, format!("https://api.github.com/{path}"))
        .bearer_auth(token);
    if !data.is_null() {
        req = req.json(&data);
    }
    let res = req.send().context("github")?;
    match res.status().as_u16() {
        204 => Ok(V::Null),
        200..=299 => Ok(res.json()?),
        401 => bail!("unauthorized"),
        403 | 404 => bail!("permission"),
        409 | 422 => bail!("conflict"),
        _ => bail!("github"),
    }
}
pub fn signin(form: &Fields) -> Result<Session> {
    let token = field(form, "token");
    ensure!(!token.is_empty() && token.len() < 512, "invalid");
    let u = api(token, "GET", "user", V::Null)?;
    Ok(Session {
        actor: u["id"].as_u64().context("forbidden")?.to_string(),
        login: text(&u, "login").into(),
        token: token.into(),
        ..Default::default()
    })
}
pub fn selected(token: &str, slug: &str, id: u64) -> Result<V> {
    ensure!(github::slug_ok(slug) && id > 0, "invalid");
    let r = api(token, "GET", &format!("repos/{slug}"), V::Null)?;
    ensure!(
        r["id"] == id && github::slug_ok(text(&r, "full_name")),
        "permission"
    );
    ensure!(
        r["permissions"]["push"] == true || r["permissions"]["admin"] == true,
        "permission"
    );
    Ok(r)
}
fn directory_file(id: u64) -> Result<std::path::PathBuf> {
    let root = std::path::PathBuf::from(setting("DB_DATABASE", "pulse.sqlite"));
    let dir = root.with_file_name("workspaces");
    std::fs::create_dir_all(&dir)?;
    Ok(dir.join(format!("{id}.sqlite")))
}
pub fn connect(s: &Session, r: &V) -> Result<Connection> {
    let slug = text(r, "full_name");
    let db = Connection::open(directory_file(s.repo)?)?;
    initialize(&db, s, r, slug)?;
    Ok(db)
}
fn initialize(db: &Connection, s: &Session, r: &V, slug: &str) -> Result<()> {
    db.busy_timeout(Duration::from_secs(8))?;
    db.execute_batch("PRAGMA foreign_keys=ON;")?;
    db.execute_batch(include_str!("schema.sql"))?;
    db.execute_batch("CREATE TABLE IF NOT EXISTS pulse_cache(name TEXT PRIMARY KEY,body TEXT NOT NULL,expires INTEGER NOT NULL);
 CREATE TEMP TABLE scope(id INTEGER PRIMARY KEY,slug TEXT); CREATE TEMP TABLE identity(owner TEXT NOT NULL);")?;
    let owner = r["owner"]["id"].as_u64().context("github")?.to_string();
    db.execute("INSERT INTO identity VALUES(?)", [&owner])?;
    db.execute("INSERT INTO projects(id,slug) VALUES(1,?) ON CONFLICT(id) DO UPDATE SET slug=excluded.slug WHERE slug!=excluded.slug",[slug])?;
    db.execute(
        "INSERT INTO scope SELECT id,slug FROM projects WHERE id=1",
        [],
    )?;
    db.execute("INSERT INTO people(demo,github,login,role,state) VALUES(0,?,?,'developer','active') ON CONFLICT(demo,github) DO UPDATE SET login=excluded.login,state='active',role=CASE WHEN people.role='blocked' THEN 'developer' ELSE people.role END WHERE people.login!=excluded.login OR people.state!='active'",params![s.actor,s.login])?;
    Ok(())
}
pub fn switch(mut s: Session, form: &Fields, create: bool) -> Result<Response> {
    let r = if create {
        let name = field(form, "name");
        ensure!(
            name.len() <= 100 && github::slug_ok(&format!("u/{name}")),
            "invalid"
        );
        let r = api(
            &s.token,
            "POST",
            "user/repos",
            json!({"name":name,"description":field(form,"description"),"private":field(form,"visibility")!="public","auto_init":true}),
        )?;
        ensure!(
            r["id"].is_u64() && github::slug_ok(text(&r, "full_name")),
            "github"
        );
        r
    } else {
        selected(
            &s.token,
            field(form, "slug"),
            field(form, "repo").parse().context("invalid")?,
        )?
    };
    s.repo = r["id"].as_u64().context("github")?;
    s.slug = text(&r, "full_name").into();
    let mut db = connect(&s, &r)?;
    if !create {
        for page in 1..=10 {
            let Ok(V::Array(users)) = api(
                &s.token,
                "GET",
                &format!("repos/{}/collaborators?per_page=100&page={page}", s.slug),
                V::Null,
            ) else {
                break;
            };
            for user in users.iter().filter(|u| u["permissions"]["push"] == true) {
                if let (Some(id), Some(login)) = (user["id"].as_u64(), user["login"].as_str()) {
                    db.execute("INSERT INTO people(demo,github,login,role,state) VALUES(0,?,?,'developer','active') ON CONFLICT(demo,github) DO UPDATE SET login=excluded.login,state='active',role=CASE WHEN people.role='blocked' THEN 'developer' ELSE people.role END",params![id.to_string(),login])?;
                }
            }
            if users.len() < 100 {
                break;
            }
        }
    }
    if db.query_row("SELECT synced_at IS NULL OR synced_at<datetime('now','-15 minutes') FROM projects WHERE id=1",[],|row|row.get::<_,bool>(0))?{
 let _=github::one(&mut db,&s.slug,&s.token);
 }
    Ok(cookie(Redirect::to("/").into_response(), &insert(s)))
}
pub fn manage(s: &Session, r: &V, path: &str, f: &Fields, db: &mut Connection) -> Result<Response> {
    let base = format!("repos/{}", s.slug);
    let get = |k: &str| field(f, k);
    let admin = r["permissions"]["admin"] == true;
    let to = match path {
        "/repo/commit" => {
            let file = get("file");
            let msg = get("message");
            ensure!(
                file.len() <= 240
                    && file.split('/').all(|part| !matches!(part, "" | "." | "..")
                        && part
                            .bytes()
                            .all(|c| c.is_ascii_alphanumeric() || b"._-".contains(&c)))
                    && !msg.is_empty()
                    && msg.len() <= 500,
                "invalid"
            );
            api(
                &s.token,
                "PUT",
                &format!("{base}/contents/{file}"),
                json!({"message":msg,"content":STANDARD.encode(f.get("content").context("invalid")?)}),
            )?;
            let _ = github::one(db, &s.slug, &s.token);
            "/?tab=commits"
        }
        "/repo/settings" => {
            ensure!(admin, "forbidden");
            ensure!(get("description").chars().count() <= 350, "invalid");
            api(
                &s.token,
                "PATCH",
                &base,
                json!({"description":get("description"),"has_issues":get("issues")=="on"}),
            )?;
            "/team"
        }
        "/repo/invite" => {
            ensure!(admin, "forbidden");
            let login = get("login");
            ensure!(
                !login.is_empty()
                    && login.len() <= 39
                    && login
                        .bytes()
                        .all(|b| b.is_ascii_alphanumeric() || b == b'-'),
                "invalid"
            );
            let person = api(&s.token, "GET", &format!("users/{login}"), V::Null)?;
            let id = person["id"].as_u64().context("github")?.to_string();
            ensure!(id != s.actor && id != db::leader(db)?, "forbidden");
            let role = get("role");
            ensure!(matches!(role, "developer" | "lead"), "invalid");
            api(
                &s.token,
                "PUT",
                &format!("{base}/collaborators/{login}"),
                json!({"permission":"push"}),
            )?;
            db.execute("INSERT INTO people(demo,github,login,role,state) VALUES(0,?,?,?,'invited') ON CONFLICT(demo,github) DO UPDATE SET role=excluded.role,login=excluded.login,state=CASE WHEN people.state='active' THEN 'active' ELSE 'invited' END",params![id,text(&person,"login"),role])?;
            "/team"
        }
        "/repo/revoke" => {
            ensure!(admin, "forbidden");
            let id = get("github");
            ensure!(
                valid_id(id) && id != s.actor && id != db::leader(db)?,
                "forbidden"
            );
            let login = db.query_row(
                "SELECT login FROM people WHERE github=? AND demo=0",
                [id],
                |row| row.get::<_, String>(0),
            )?;
            ensure!(
                login
                    .bytes()
                    .all(|b| b.is_ascii_alphanumeric() || b == b'-'),
                "invalid"
            );
            let person = api(&s.token, "GET", &format!("users/{login}"), V::Null)?;
            ensure!(person["id"].to_string() == id, "forbidden");
            api(
                &s.token,
                "DELETE",
                &format!("{base}/collaborators/{login}"),
                V::Null,
            )?;
            change(
                db,
                "/members",
                &Fields::from([
                    ("github".into(), id.into()),
                    ("role".into(), "blocked".into()),
                ]),
                &s.actor,
                true,
                false,
            )?;
            "/team"
        }
        _ => bail!("missing"),
    };
    Ok(Redirect::to(to).into_response())
}

#[test]
fn projects_have_separate_roles_and_tasks() -> Result<()> {
    let mut first = Connection::open_in_memory()?;
    let second = Connection::open_in_memory()?;
    let s = Session {
        actor: "123".into(),
        login: "me".into(),
        ..Default::default()
    };
    initialize(&first, &s, &json!({"owner":{"id":123}}), "me/a")?;
    initialize(&second, &s, &json!({"owner":{"id":789}}), "other/b")?;
    assert_eq!(member(&first, "123")?.unwrap()["role"], "lead");
    assert_eq!(member(&second, "123")?.unwrap()["role"], "developer");
    let form = serde_urlencoded::from_str("title=Alpha&priority=normal&owner=123&stage=todo")?;
    change(&mut first, "/work/tickets", &form, "123", true, false)?;
    assert_eq!(rows(&first, "SELECT * FROM tickets", [])?.len(), 1);
    assert!(rows(&second, "SELECT * FROM tickets", [])?.is_empty());
    assert!(
        dashboard::search(&second, "Alpha")?
            .as_array()
            .unwrap()
            .is_empty()
    );
    Ok(())
}
#[test]
fn non_admin_cannot_manage_github() -> Result<()> {
    let mut db = Connection::open_in_memory()?;
    for path in ["/repo/settings", "/repo/revoke", "/repo/invite"] {
        assert_eq!(
            manage(
                &Session::default(),
                &json!({"permissions":{"admin":false}}),
                path,
                &Fields::new(),
                &mut db
            )
            .unwrap_err()
            .to_string(),
            "forbidden"
        );
    }
    Ok(())
}
#[test]
fn switching_rotates_form_tokens() {
    let a = insert(Session::default());
    let b = insert(Session::default());
    let mut pool = SESSIONS.lock().unwrap();
    assert_ne!(pool.remove(&a).unwrap().csrf, pool.remove(&b).unwrap().csrf);
}
