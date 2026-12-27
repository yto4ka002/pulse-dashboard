mod dashboard;
mod db;
mod export;
mod github;
mod jobs;
mod spaces;
use anyhow::{Context, Result, bail, ensure};
use axum::{
    Json, Router,
    body::Bytes,
    extract::ConnectInfo,
    http::{HeaderMap, Method, Uri},
    response::{Html, IntoResponse, Redirect, Response},
};
use chrono::{Days, NaiveDate, Utc};
use db::*;
use rusqlite::{Connection, OptionalExtension, params};
use serde_json::{Value as V, json};
use std::{
    collections::HashMap,
    net::SocketAddr,
    sync::{LazyLock, Mutex},
    time::Duration,
};
type Fields = HashMap<String, String>;
fn env(k: &str) -> String {
    std::env::var(k).unwrap_or_default()
}
fn setting(k: &str, d: &str) -> String {
    let s = env(k);
    if s.is_empty() { d.into() } else { s }
}
fn demo() -> bool {
    env("DASHBOARD_DEMO") == "true"
}
fn callback() -> String {
    format!(
        "{}/callback",
        setting("APP_URL", "http://127.0.0.1:8000").trim_end_matches('/')
    )
}
fn today() -> NaiveDate {
    Utc::now().date_naive()
}
fn text<'a>(v: &'a V, k: &str) -> &'a str {
    v[k].as_str().unwrap_or("")
}
fn count(v: &V, k: &str) -> usize {
    v[k].as_array().map_or(0, Vec::len)
}
fn field<'a>(f: &'a Fields, k: &str) -> &'a str {
    f.get(k).map(|s| s.trim()).unwrap_or("")
}
const MENU: [(&str, &str); 9] = [
    ("/", "Обзор"),
    ("/board", "Доска"),
    ("/sprints", "Спринты"),
    ("/calendar", "Календарь"),
    ("/team", "Команда"),
    ("/notifications", "Уведомления"),
    ("/reports", "Отчёты"),
    ("/history", "Журнал"),
    ("/repositories", "Мои репозитории"),
];
#[derive(Clone, Default)]
struct Session {
    actor: String,
    login: String,
    slug: String,
    repo: u64,
    token: String,
    csrf: String,
    state: String,
    end: i64,
}
static SESSIONS: LazyLock<Mutex<HashMap<String, Session>>> = LazyLock::new(Default::default);
static LIMIT: LazyLock<Mutex<HashMap<String, u32>>> = LazyLock::new(Default::default);
fn nonce() -> String {
    use rand::Rng;
    rand::rngs::OsRng
        .sample_iter(rand::distributions::Alphanumeric)
        .take(48)
        .map(char::from)
        .collect()
}
fn cookie(mut r: Response, id: &str) -> Response {
    let secure = if callback().starts_with("https://") {
        "; Secure"
    } else {
        ""
    };
    r.headers_mut().insert(
        "set-cookie",
        format!(
            "pulse_sid={id}; HttpOnly; SameSite=Lax; Path=/; Max-Age={}{}",
            if id.is_empty() { 0 } else { 28800 },
            secure
        )
        .parse()
        .unwrap(),
    );
    r
}
fn insert(mut s: Session) -> String {
    let id = nonce();
    s.csrf = nonce();
    s.end = Utc::now().timestamp() + 28800;
    SESSIONS.lock().unwrap().insert(id.clone(), s);
    id
}
fn render(v: V) -> Result<Response> {
    let mut e = minijinja::Environment::new();
    e.add_template("base.html", include_str!("../templates/base.html"))?;
    e.add_template("home.html", include_str!("../templates/home.html"))?;
    e.add_template("work.html", include_str!("../templates/work.html"))?;
    e.add_template("repos.html", include_str!("../templates/repos.html"))?;
    Ok(Html(e.get_template("base.html")?.render(v)?).into_response())
}
fn handle(ip: SocketAddr, m: Method, u: Uri, h: HeaderMap, b: Bytes) -> Result<Response> {
    let path = u.path();
    let post = m == Method::POST || m == Method::DELETE;
    ensure!(post || m == Method::GET, "missing");
    let header = |k: &str| h.get(k).and_then(|v| v.to_str().ok()).unwrap_or("");
    let mut db = open()?;
    if path == "/health" {
        db.query_row("SELECT count(*) FROM git_commits", [], |_| Ok(()))?;
        return Ok(Json(json!({"status":"ok"})).into_response());
    }
    let q: Fields = serde_urlencoded::from_str(u.query().unwrap_or("")).context("invalid")?;
    let sid = header("cookie")
        .split(';')
        .find_map(|s| s.trim().strip_prefix("pulse_sid="))
        .unwrap_or("");
    let now = Utc::now().timestamp();
    let session = {
        let mut pool = SESSIONS.lock().unwrap();
        pool.retain(|_, s| s.end > now);
        pool.get(sid).cloned()
    };
    let oauth = !env("GITHUB_CLIENT_ID").is_empty() && !env("GITHUB_CLIENT_SECRET").is_empty();
    let local = env("PULSE_LOCAL_ACCESS") == "true"
        && !oauth
        && !demo()
        && (ip.ip().is_loopback() || env("PULSE_CONTAINER") == "true")
        && matches!(
            header("host").split(':').next(),
            Some("localhost" | "127.0.0.1")
        )
        && !h.contains_key("forwarded")
        && !h.contains_key("x-forwarded-for");
    if matches!(
        path,
        "/connect"
            | "/login"
            | "/callback"
            | "/refresh"
            | "/summary"
            | "/repositories"
            | "/export.pdf"
    ) {
        let mut map = LIMIT.lock().unwrap();
        let window = format!("{}:", now / 60);
        map.retain(|k, _| k.starts_with(&window));
        let limit = match path {
            "/refresh" => 2,
            "/summary" => 5,
            "/repositories" => 60,
            _ => 10,
        };
        let n = map.entry(format!("{window}{}{path}", ip.ip())).or_default();
        *n += 1;
        ensure!(*n <= limit, "limit");
    }
    if !demo()
        && ((path == "/connect")
            || (path == "/login" && !oauth)
            || (path == "/"
                && !post
                && !local
                && session.as_ref().is_none_or(|s| s.actor.is_empty())))
    {
        if post {
            ensure!(
                path == "/connect"
                    && (callback().starts_with("https://")
                        || matches!(
                            header("host").split(':').next(),
                            Some("localhost" | "127.0.0.1")
                        )),
                "forbidden"
            );
            let f: Fields = serde_urlencoded::from_bytes(&b).context("invalid")?;
            let pending = session.context("forbidden")?;
            ensure!(
                !pending.csrf.is_empty() && pending.csrf == field(&f, "_token"),
                "forbidden"
            );
            let account = spaces::signin(&f)?;
            SESSIONS.lock().unwrap().remove(sid);
            return Ok(cookie(
                Redirect::to("/repositories").into_response(),
                &insert(account),
            ));
        }
        let id = insert(Session::default());
        let csrf = SESSIONS.lock().unwrap()[&id].csrf.clone();
        let mut env = minijinja::Environment::new();
        env.add_template("login.html", include_str!("../templates/login.html"))?;
        return Ok(cookie(
            Html(
                env.get_template("login.html")?
                    .render(json!({"csrf":csrf,"oauth":oauth}))?,
            )
            .into_response(),
            &id,
        ));
    }
    if path == "/login" && !post && oauth {
        let state = nonce();
        let query = serde_urlencoded::to_string([
            ("client_id", env("GITHUB_CLIENT_ID")),
            ("state", state.clone()),
            ("redirect_uri", callback()),
            ("prompt", "select_account".into()),
            ("scope", "repo".into()),
        ])?;
        SESSIONS.lock().unwrap().remove(sid);
        return Ok(cookie(
            Redirect::to(&format!("https://github.com/login/oauth/authorize?{query}"))
                .into_response(),
            &insert(Session {
                state,
                ..Default::default()
            }),
        ));
    }
    if path == "/callback" && !post && oauth && !demo() {
        let pending = SESSIONS.lock().unwrap().remove(sid).context("forbidden")?;
        ensure!(
            !pending.state.is_empty()
                && pending.state == field(&q, "state")
                && !field(&q, "code").is_empty(),
            "forbidden"
        );
        let (actor, login, token) = github::oauth(field(&q, "code"))?;
        return Ok(cookie(
            Redirect::to("/repositories").into_response(),
            &insert(Session {
                actor,
                login,
                token,
                ..Default::default()
            }),
        ));
    }
    let fresh = session.is_none();
    let (key, s) = if let Some(s) = session {
        (sid.to_string(), s)
    } else if !post && (local || demo()) {
        let key = insert(Session {
            actor: if local { "local".into() } else { owner() },
            ..Default::default()
        });
        let s = SESSIONS.lock().unwrap()[&key].clone();
        (key, s)
    } else {
        bail!("unauthorized")
    };
    let account = !s.token.is_empty();
    let local = local && !account;
    let form: Fields = if post {
        serde_urlencoded::from_bytes(&b).context("invalid")?
    } else {
        Fields::new()
    };
    if post {
        ensure!(
            !s.csrf.is_empty() && field(&form, "_token") == s.csrf,
            "forbidden"
        );
        if path == "/logout" {
            SESSIONS.lock().unwrap().remove(sid);
            return Ok(cookie(Redirect::to("/").into_response(), ""));
        }
        if account && matches!(path, "/choose" | "/create") {
            let response = spaces::switch(s, &form, path == "/create")?;
            SESSIONS.lock().unwrap().remove(sid);
            return Ok(response);
        }
    }
    if account && !post && path == "/repositories" {
        return render(
            json!({"path":path,"menu":MENU,"user":{"login":s.login},"csrf":s.csrf,"personal":github::personal(&s.token,&q)?,"slug":s.slug}),
        );
    }
    let mut repo = V::Null;
    if account {
        if s.repo == 0 {
            return Ok(Redirect::to("/repositories").into_response());
        }
        repo = spaces::selected(&s.token, &s.slug, s.repo)?;
        db = spaces::connect(&s, &repo)?;
        if path=="/"&&!post && db.execute("INSERT INTO pulse_cache(name,body,expires) SELECT 'sync','',unixepoch()+900 FROM projects WHERE failed=0 AND synced_at<datetime('now','-15 minutes') ON CONFLICT(name) DO UPDATE SET expires=excluded.expires WHERE pulse_cache.expires<=unixepoch()",[])?==1 {
            let _=github::one(&mut db,&s.slug,&s.token);
        }
    }
    let mut user = if local && s.actor == "local" {
        json!({"login":"Локально","role":"lead"})
    } else {
        member(&db, &s.actor)?
            .filter(|v| v["state"] == "active")
            .context("unauthorized")?
    };
    let manage = !account || repo["permissions"]["admin"] == true;
    if account && manage {
        user["role"] = json!("lead");
    }
    let admin = user["role"] == "lead";
    if !account {
        scoped(&db)?;
    }
    if post {
        if account && path.starts_with("/repo/") {
            return spaces::manage(&s, &repo, path, &form, &mut db);
        }
        if account && path == "/members" {
            ensure!(
                manage
                    && field(&form, "role") != "blocked"
                    && member(&db, field(&form, "github"))?.is_some(),
                "forbidden"
            );
        }
        let to = match path {
            "/read" => {
                jobs::mark(&db, &s.actor, &jobs::alerts(&db, &s.actor)?)?;
                "/notifications"
            }
            "/refresh" => {
                ensure!(admin && !demo(), "forbidden");
                if account {
                    github::one(&mut db, &s.slug, &s.token)?;
                } else {
                    github::refresh(&mut db)?;
                }
                "/"
            }
            "/summary" => {
                ensure!(!demo(), "forbidden");
                return Ok(Json(match jobs::summary(&db, &dashboard::data(&db, &q)?) {
                    Ok(t) => json!({"summary":t}),
                    Err(_) => {
                        json!({"error":"Проверьте синхронизацию GitHub, ключ и квоту Gemini."})
                    }
                })
                .into_response());
            }
            _ => change(
                &mut db,
                path,
                &form,
                &s.actor,
                admin,
                m == Method::DELETE || field(&form, "_method") == "DELETE",
            )?,
        };
        return Ok(Redirect::to(to).into_response());
    }
    let response = match path {
        "/search" => Json(dashboard::search(&db, field(&q, "q"))?).into_response(),
        "/export" | "/export.pdf" => {
            export::download(&dashboard::data(&db, &q)?, path.ends_with("pdf"))?
        }
        _ => {
            ensure!(MENU.iter().any(|(p, _)| *p == path), "missing");
            let alerts = jobs::alerts(&db, &s.actor)?;
            let mut v = json!({"menu":MENU,"path":path,"user":user,"owner":leader(&db)?,"admin":admin,"manage":manage,"slug":s.slug,"repo":repo,"local":local,"demo":demo(),"today":today().to_string(),"csrf":s.csrf,"gemini":!env("GEMINI_API_KEY").is_empty(),"alerts":alerts,"unread":alerts.iter().filter(|a|a["seen"]==false).count()});
            match path {
                "/" => v["d"] = dashboard::data(&db, &q)?,
                "/repositories" => {
                    ensure!(!local && !demo(), "forbidden");
                    v["personal"] = github::personal(&s.token, &q)?
                }
                _ => dashboard::workspace(&db, path, &q, &mut v)?,
            }
            render(v)?
        }
    };
    Ok(if fresh {
        cookie(response, &key)
    } else {
        response
    })
}
async fn route(
    ConnectInfo(ip): ConnectInfo<SocketAddr>,
    m: Method,
    u: Uri,
    h: HeaderMap,
    b: Bytes,
) -> Response {
    let mut response=tokio::task::spawn_blocking(move||handle(ip,m,u,h,b)).await.unwrap_or_else(|_|Err(anyhow::anyhow!("internal"))).unwrap_or_else(|e|{
 let (status,msg)=match e.to_string().as_str(){
 "permission"=>(403,"Нет доступа к проекту. Проверьте права GitHub и разрешения токена."),"conflict"=>(409,"GitHub отклонил изменение. Проверьте имя, ветку и путь к файлу."),"invalid"=>(422,"Проверьте поля формы"),"missing"=>(404,"Страница не найдена"),"forbidden"=>(403,"Доступ закрыт"),"limit"|"busy"=>(429,"Повторите через минуту"),"unauthorized"=>(403,"Войдите в Pulse через GitHub"),"github"=>(502,"GitHub не вернул данные"),_=>{if let Some(t)=e.downcast_ref::<minijinja::Error>(){eprintln!("{t}");} (500,"Ошибка сервера Pulse")}};
 (axum::http::StatusCode::from_u16(status).unwrap(),Html(format!("<meta charset=utf-8><link href=/pulse.css rel=stylesheet><main class=wrap><h1>Pulse</h1><p>{msg}</p><a class='btn primary' href=/login>Войти через GitHub</a><a href=/repositories>Мои репозитории</a> · <a href=/>На главную</a></main>"))).into_response()
 });
    for (k, v) in [
        ("cache-control", "private, no-store"),
        ("referrer-policy", "no-referrer"),
        ("x-content-type-options", "nosniff"),
        ("x-frame-options", "DENY"),
    ] {
        response.headers_mut().insert(k, v.parse().unwrap());
    }
    response
}
fn main() -> Result<()> {
    dotenvy::from_path(".env").ok();
    let mut db = open()?;
    db::init(&mut db)?;
    match std::env::args().nth(1).as_deref() {
        Some("scheduler") => return jobs::run(&mut db),
        Some("sync") => return github::refresh(&mut db),
        Some("check") => {
            scoped(&db)?;
            dashboard::data(&db, &Fields::new())?;
            return Ok(());
        }
        _ => {}
    }
    drop(db);
    let addr = setting("PULSE_BIND", "127.0.0.1:8000");
    let mut app = Router::new()
        .fallback(route)
        .layer(axum::extract::DefaultBodyLimit::max(65536));
    for (url, body, kind) in [
        (
            "/pulse.css",
            include_str!("../public/pulse.css"),
            "text/css",
        ),
        (
            "/workspace.css",
            include_str!("../public/workspace.css"),
            "text/css",
        ),
        (
            "/pulse.js",
            include_str!("../public/pulse.js"),
            "text/javascript",
        ),
        (
            "/workspace.js",
            include_str!("../public/workspace.js"),
            "text/javascript",
        ),
    ] {
        app = app.route(
            url,
            axum::routing::get(move || async move { ([("content-type", kind)], body) }),
        );
    }
    tokio::runtime::Runtime::new()?.block_on(async {
        let listener = tokio::net::TcpListener::bind(&addr).await?;
        println!("Pulse {addr}");
        axum::serve(
            listener,
            app.into_make_service_with_connect_info::<SocketAddr>(),
        )
        .await
    })?;
    Ok(())
}

#[cfg(test)]
mod tests;
