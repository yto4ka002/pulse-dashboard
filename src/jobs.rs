use super::*;
use sha2::{Digest, Sha256};
fn hash(s: &str) -> String {
    format!("{:x}", Sha256::digest(s.as_bytes()))
}
pub fn alerts(db: &Connection, user: &str) -> Result<Vec<V>> {
    let mut items=rows(db,"SELECT 'due:'||id||':'||due||':'||(due<date('now')) AS key,CASE WHEN due<date('now') THEN 'Просрочено' ELSE 'Срок близко' END AS label,title||' · '||due AS text,'/board#ticket-'||id AS link FROM tickets WHERE demo=? AND stage!='done' AND due<=date('now','+1 day')
 UNION ALL SELECT 'ci:'||project_id||':'||run||':'||attempt,'Ошибка CI',slug||' · '||workflow||' #'||run,'/?tab=errors#activity' FROM runs JOIN scope ON scope.id=project_id WHERE result='failure' AND finished>=datetime('now','-1 day')
 UNION ALL SELECT 'pr:'||project_id||':'||number||':'||(opened<=datetime('now','-1 day')),CASE WHEN opened<=datetime('now','-1 day') THEN 'Ревью от суток' ELSE 'Новый PR' END,slug||' #'||number||' · '||title,'/?tab=queue#activity' FROM pulls JOIN scope ON scope.id=project_id WHERE waiting=1",[demo()])?;
    for i in &mut items {
        let key = hash(text(i, "key"));
        i["seen"] = json!(db.query_row(
            "SELECT EXISTS(SELECT 1 FROM receipts WHERE demo=? AND recipient=? AND fingerprint=?)",
            params![demo(), user, key],
            |r| r.get::<_, bool>(0)
        )?);
        i["hash"] = json!(key);
    }
    items.sort_by_key(|i| i["seen"] == true);
    Ok(items)
}
pub fn mark(db: &Connection, user: &str, items: &[V]) -> Result<()> {
    for i in items {
        db.execute(
            "INSERT OR IGNORE INTO receipts(demo,recipient,fingerprint) VALUES(?,?,?)",
            params![demo(), user, text(i, "hash")],
        )?;
    }
    Ok(())
}
pub fn capture(db: &Connection, day: NaiveDate) -> Result<()> {
    let d = day.to_string();
    db.execute("INSERT OR REPLACE INTO digests(demo,day,body) SELECT ?1,?2,
 'Коммиты · '||(SELECT count(*) FROM git_commits WHERE project_id IN (SELECT id FROM scope) AND date(committed_at)=?2)||char(10)||
 'Слияния PR · '||(SELECT count(*) FROM pulls WHERE project_id IN (SELECT id FROM scope) AND date(merged)=?2)||char(10)||
 'Успешные CI · '||(SELECT coalesce(sum(result='success'),0)||' из '||count(*) FROM runs WHERE project_id IN (SELECT id FROM scope) AND date(finished)=?2)||char(10)||
 'Завершено задач · '||(SELECT count(*)||char(10)||coalesce(group_concat('✓ '||title,char(10)),'') FROM tickets WHERE demo=?1 AND date(completed)=?2)||char(10)||
 (SELECT coalesce(group_concat('Календарь · '||title,char(10)),'') FROM agenda WHERE demo=?1 AND day=?2)",params![demo(),d])?;
    Ok(())
}
fn notify(db: &Connection) -> Result<()> {
    let chat = env("TELEGRAM_CHAT_ID");
    let bot = env("TELEGRAM_BOT_TOKEN");
    if demo() || bot.is_empty() || chat.is_empty() {
        return Ok(());
    }
    let recipient = format!("telegram:{chat}");
    let items = alerts(db, &recipient)?
        .into_iter()
        .filter(|v| v["seen"] == false && !text(v, "key").starts_with("pr:"))
        .take(10)
        .collect::<Vec<_>>();
    if items.is_empty() {
        return Ok(());
    }
    let body = items
        .iter()
        .map(|i| {
            format!(
                "{} · {}",
                text(i, "label"),
                text(i, "text").chars().take(180).collect::<String>()
            )
        })
        .collect::<Vec<_>>()
        .join("\n");
    let res=github::client()?.post(format!("https://api.telegram.org/bot{bot}/sendMessage")).json(&json!({"chat_id":chat,"text":format!("Pulse\n{body}"),"link_preview_options":{"is_disabled":true}})).send()?.json::<V>()?;
    ensure!(res["ok"] == true, "telegram");
    mark(db, &recipient, &items)
}
pub fn run(db: &mut Connection) -> Result<()> {
    let mut last = None;
    loop {
        if !demo() && env("PULSE_LOCAL_ACCESS") == "true" && github::refresh(db).is_err() {
            eprintln!("GitHub sync failed");
        }
        scoped(db)?;
        if last != Some(today()) && Utc::now().format("%H:%M").to_string().as_str() >= "00:05" {
            capture(db, today() - Days::new(1))?;
            if !demo() {
                let root = std::path::PathBuf::from(setting("DB_DATABASE", "pulse.sqlite"))
                    .with_file_name("workspaces");
                if let Ok(files) = std::fs::read_dir(root) {
                    for file in files.flatten() {
                        let path = file.path();
                        if path.extension().and_then(|s| s.to_str()) != Some("sqlite") {
                            continue;
                        }
                        let result = (|| -> Result<()> {
                            let space = Connection::open(path)?;
                            space.execute_batch("CREATE TEMP TABLE scope AS SELECT id,slug FROM projects WHERE demo=0;")?;
                            capture(&space, today() - Days::new(1))
                        })();
                        if result.is_err() {
                            eprintln!("Workspace report failed");
                        }
                    }
                }
            }
            last = Some(today());
        }
        if notify(db).is_err() {
            eprintln!("Telegram failed");
        }
        std::thread::sleep(Duration::from_secs(900));
    }
}
pub fn summary(db: &Connection, d: &V) -> Result<String> {
    let model = setting("GEMINI_MODEL", "gemini-3.1-flash-lite");
    let key = env("GEMINI_API_KEY");
    ensure!(
        !key.is_empty()
            && model.starts_with("gemini-")
            && model
                .bytes()
                .all(|c| c.is_ascii_alphanumeric() || b".-".contains(&c))
            && !d["updated"].is_null(),
        "gemini"
    );
    let mut stats = json!({});
    for k in ["days", "failed", "previous", "late", "total", "score"] {
        stats[k] = d[k].clone();
    }
    for k in ["commits", "authors", "queue", "merged", "errors"] {
        stats[k] = json!(count(d, k));
    }
    stats["tasks"] = json!(rows(
        db,
        "SELECT count(*) AS open,coalesce(sum(due<date('now')),0) AS overdue FROM tickets WHERE stage!='done' AND demo=?",
        [demo()]
    )?);
    let name = hash(&format!("{model}{stats}"));
    if let Some(body) = db
        .query_row(
            "SELECT body FROM pulse_cache WHERE name=? AND expires>unixepoch()",
            [&name],
            |r| r.get(0),
        )
        .optional()?
    {
        return Ok(body);
    }
    let prompt = format!(
        "Кратко по-русски без Markdown до 90 слов. Итог, риск и действие. Не выдумывай причины. total — запуски CI, errors — ошибки CI, previous — слияния в предыдущем периоде, late — ревью от суток. При failed данные устарели. {stats}"
    );
    let r = github::client()?
        .post(format!(
            "https://generativelanguage.googleapis.com/v1beta/models/{model}:generateContent"
        ))
        .header("x-goog-api-key", key)
        .json(&json!({"contents":[{"parts":[{"text":prompt}]}]}))
        .send()?
        .error_for_status()?
        .json::<V>()?;
    let s = r["candidates"][0]["content"]["parts"]
        .as_array()
        .context("gemini")?
        .iter()
        .filter(|p| p["thought"] != true)
        .map(|p| text(p, "text"))
        .collect::<Vec<_>>()
        .join("\n");
    ensure!(!s.is_empty(), "gemini");
    db.execute(
        "INSERT OR REPLACE INTO pulse_cache VALUES(?,?,unixepoch()+900)",
        params![name, s],
    )?;
    Ok(s)
}
