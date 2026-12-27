use super::*;
use rusqlite::{Params, types::ValueRef};
pub fn open() -> Result<Connection> {
    let db = Connection::open(setting("DB_DATABASE", "pulse.sqlite"))?;
    db.busy_timeout(Duration::from_secs(8))?;
    db.execute_batch("PRAGMA foreign_keys=ON;")?;
    Ok(db)
}
pub fn rows(db: &Connection, sql: &str, args: impl Params) -> Result<Vec<V>> {
    let mut s = db.prepare(sql)?;
    let names = s
        .column_names()
        .into_iter()
        .map(String::from)
        .collect::<Vec<_>>();
    let list = s
        .query_map(args, |r| {
            let mut v = json!({});
            for (i, key) in names.iter().enumerate() {
                v[key] = match r.get_ref(i)? {
                    ValueRef::Null => V::Null,
                    ValueRef::Integer(x) => json!(x),
                    ValueRef::Real(x) => json!(x),
                    ValueRef::Text(x) => json!(String::from_utf8_lossy(x)),
                    ValueRef::Blob(_) => V::Null,
                };
            }
            Ok(v)
        })?
        .collect::<rusqlite::Result<_>>()?;
    Ok(list)
}
pub fn init(db: &mut Connection) -> Result<()> {
    db.execute_batch(include_str!("schema.sql"))?;
    db.execute_batch("CREATE TABLE IF NOT EXISTS pulse_cache (name TEXT PRIMARY KEY,body TEXT NOT NULL,expires INTEGER NOT NULL);")?;
    let tx = db.transaction()?;
    let ids = if demo() {
        "249853300,249831301,370141547".to_string()
    } else {
        setting("TEAM_IDS", "249853300,249831301,370141547")
    };
    for id in ids.split(',').map(str::trim).filter(|s| valid_id(s)) {
        let login = match id {
            "249853300" => "yto4ka002",
            "249831301" => "Lectios-name",
            "370141547" => "qqqqzzzzm",
            _ => &format!("GitHub #{id}"),
        };
        tx.execute("INSERT OR IGNORE INTO people(demo,github,login,role,state) VALUES(?,?,?,'developer','active')",params![demo(),id,login])?;
    }
    if demo()
        && tx.query_row("SELECT count(*) FROM projects WHERE demo=1", [], |r| {
            r.get::<_, i64>(0)
        })? == 0
    {
        tx.execute_batch(include_str!("demo.sql"))?;
    }
    tx.commit()?;
    Ok(())
}
pub fn valid_id(s: &str) -> bool {
    (1..=15).contains(&s.len()) && !s.starts_with('0') && s.bytes().all(|b| b.is_ascii_digit())
}
pub fn owner() -> String {
    if demo() {
        "249853300".into()
    } else {
        setting("PULSE_OWNER_ID", &setting("LEAD_ID", "249853300"))
    }
}
pub fn leader(db: &Connection) -> Result<String> {
    if db.query_row(
        "SELECT EXISTS(SELECT 1 FROM sqlite_temp_master WHERE name='identity')",
        [],
        |r| r.get::<_, bool>(0),
    )? {
        return Ok(db.query_row("SELECT owner FROM identity", [], |r| r.get(0))?);
    }
    Ok(owner())
}
pub fn member(db: &Connection, id: &str) -> Result<Option<V>> {
    Ok(rows(db,"SELECT *,CASE WHEN github=? THEN 'lead' ELSE role END AS role FROM people WHERE demo=? AND github=? AND state!='blocked'",params![leader(db)?,demo(),id])?.pop())
}
pub fn projects() -> Vec<String> {
    setting("GITHUB_PROJECTS", "yto4ka002/pulse-dashboard")
        .split(',')
        .map(str::trim)
        .filter(|x| !x.is_empty())
        .map(String::from)
        .collect()
}
pub fn scoped(db: &Connection) -> Result<()> {
    db.execute_batch("CREATE TEMP TABLE IF NOT EXISTS scope(id INTEGER PRIMARY KEY,slug TEXT); DELETE FROM scope;")?;
    if demo() {
        db.execute(
            "INSERT INTO scope SELECT id,slug FROM projects WHERE demo=1",
            [],
        )?;
    } else {
        for slug in projects() {
            db.execute(
                "INSERT OR IGNORE INTO scope SELECT id,slug FROM projects WHERE demo=0 AND slug=?",
                [slug],
            )?;
        }
    }
    Ok(())
}
pub fn valid_date(s: &str) -> bool {
    s.len() == 10 && NaiveDate::parse_from_str(s, "%F").is_ok()
}
pub fn change(
    db: &mut Connection,
    path: &str,
    f: &Fields,
    actor: &str,
    admin: bool,
    delete: bool,
) -> Result<&'static str> {
    let tx = db.transaction_with_behavior(rusqlite::TransactionBehavior::Immediate)?;
    let get = |k: &str| field(f, k);
    let (message, to) = if path == "/members" {
        let id = get("github");
        let role = get("role");
        ensure!(admin && actor != id && leader(&tx)? != id, "forbidden");
        ensure!(
            valid_id(id) && matches!(role, "lead" | "developer" | "blocked"),
            "invalid"
        );
        let state = if role == "blocked" {
            "blocked"
        } else if demo() || member(&tx, id)?.is_some_and(|p| p["state"] == "active") {
            "active"
        } else {
            "invited"
        };
        tx.execute("INSERT INTO people(demo,github,login,role,state) VALUES(?,?,?,?,?) ON CONFLICT(demo,github) DO UPDATE SET role=excluded.role,state=excluded.state",params![demo(),id,format!("GitHub #{id}"),role,state])?;
        if role == "blocked" {
            tx.execute(
                "UPDATE tickets SET owner=NULL WHERE demo=? AND owner=?",
                params![demo(), id],
            )?;
        }
        (format!("Участник #{id} · {role}"), "/team")
    } else {
        let mut parts = path.strip_prefix("/work/").context("missing")?.split('/');
        let table = parts.next().unwrap_or("");
        let (to, label) = match table {
            "tickets" => ("/board", "Задача"),
            "cycles" => ("/sprints", "Спринт"),
            "agenda" => ("/calendar", "Событие"),
            _ => bail!("missing"),
        };
        ensure!(admin || table == "tickets", "forbidden");
        let id = parts
            .next()
            .map(|x| x.parse::<i64>())
            .transpose()
            .context("missing")?;
        ensure!(
            parts.next().is_none() && id.is_none_or(|x| x > 0),
            "missing"
        );
        let old = if let Some(id) = id {
            Some(
                tx.query_row(
                    &format!("SELECT title FROM {table} WHERE id=? AND demo=?"),
                    params![id, demo()],
                    |r| r.get::<_, String>(0),
                )
                .optional()?
                .context("missing")?,
            )
        } else {
            None
        };
        let title = get("title");
        let action = if delete {
            "Удаление"
        } else if id.is_some() {
            "Изменение"
        } else {
            "Создание"
        };
        if delete {
            ensure!(old.is_some(), "missing");
            tx.execute(
                &format!("DELETE FROM {table} WHERE id=? AND demo=?"),
                params![id, demo()],
            )?;
        } else {
            ensure!((1..=110).contains(&title.chars().count()), "invalid");
            match table {
                "cycles" => {
                    let (a, b) = (get("starts"), get("ends"));
                    ensure!(valid_date(a) && valid_date(b) && a <= b, "invalid");
                    tx.execute("INSERT INTO cycles(id,demo,title,starts,ends) VALUES(?,?,?,?,?) ON CONFLICT(id) DO UPDATE SET title=excluded.title,starts=excluded.starts,ends=excluded.ends",params![id,demo(),title,a,b])?;
                }
                "agenda" => {
                    let (day, time, kind) = (get("day"), get("time"), get("kind"));
                    ensure!(
                        valid_date(day)
                            && time.len() == 5
                            && chrono::NaiveTime::parse_from_str(time, "%H:%M").is_ok()
                            && matches!(kind, "release" | "meeting"),
                        "invalid"
                    );
                    tx.execute("INSERT INTO agenda(id,demo,title,day,time,kind) VALUES(?,?,?,?,?,?) ON CONFLICT(id) DO UPDATE SET title=excluded.title,day=excluded.day,time=excluded.time,kind=excluded.kind",params![id,demo(),title,day,time,kind])?;
                }
                _ => {
                    let (stage, priority, due, person, cycle, details) = (
                        get("stage"),
                        get("priority"),
                        get("due"),
                        get("owner"),
                        get("cycle_id"),
                        get("details"),
                    );
                    ensure!(
                        matches!(stage, "todo" | "doing" | "review" | "done")
                            && matches!(priority, "low" | "normal" | "high")
                            && details.chars().count() <= 1500
                            && (due.is_empty() || valid_date(due)),
                        "invalid"
                    );
                    ensure!(
                        person.is_empty()
                            || member(&tx, person)?.is_some_and(|p| p["state"] == "active"),
                        "invalid"
                    );
                    ensure!(
                        cycle.is_empty()
                            || (valid_id(cycle)
                                && tx.query_row(
                                    "SELECT EXISTS(SELECT 1 FROM cycles WHERE demo=? AND id=?)",
                                    params![demo(), cycle],
                                    |r| r.get::<_, bool>(0)
                                )?),
                        "invalid"
                    );
                    tx.execute("INSERT INTO tickets(id,demo,title,details,stage,priority,due,owner,cycle_id,created_at,updated_at,completed)
 VALUES(?1,?2,?3,?4,?5,?6,nullif(?7,''),nullif(?8,''),nullif(?9,''),CURRENT_TIMESTAMP,CURRENT_TIMESTAMP,CASE WHEN ?5='done' THEN CURRENT_TIMESTAMP END)
 ON CONFLICT(id) DO UPDATE SET title=excluded.title,details=excluded.details,stage=excluded.stage,priority=excluded.priority,due=excluded.due,owner=excluded.owner,cycle_id=excluded.cycle_id,updated_at=CURRENT_TIMESTAMP,completed=CASE WHEN excluded.stage='done' THEN coalesce(tickets.completed,CURRENT_TIMESTAMP) END",params![id,demo(),title,details,stage,priority,due,person,cycle])?;
                }
            }
        }
        (
            format!(
                "{action} · {label} «{}»{}",
                if delete {
                    old.as_deref().unwrap_or("")
                } else {
                    title
                },
                if table == "tickets" && !delete {
                    format!(" · {}", get("stage"))
                } else {
                    String::new()
                }
            ),
            to,
        )
    };
    tx.execute(
        "INSERT INTO journal(demo,actor,message,created_at) VALUES(?,?,?,CURRENT_TIMESTAMP)",
        params![demo(), actor, message],
    )?;
    tx.commit()?;
    Ok(to)
}
