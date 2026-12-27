use super::*;
fn database() -> Result<Connection> {
    let mut db = Connection::open_in_memory()?;
    db::init(&mut db)?;
    scoped(&db)?;
    Ok(db)
}
#[test]
fn permissions_and_rollback() -> Result<()> {
    let mut db = database()?;
    let owner = owner();
    db.execute("INSERT OR REPLACE INTO people(demo,github,login,role,state) VALUES(?,?, 'lead','developer','active')",params![demo(),owner])?;
    assert_eq!(member(&db, &owner)?.unwrap()["role"], "lead");
    let form = serde_urlencoded::from_str("title=Release&starts=2026-03-01&ends=2026-03-07")?;
    assert!(change(&mut db, "/work/cycles", &form, "42", false, false).is_err());
    assert!(rows(&db, "SELECT * FROM journal", [])?.is_empty());
    change(&mut db, "/work/cycles", &form, &owner, true, false)?;
    let id = db.query_row("SELECT id FROM cycles WHERE title='Release'", [], |r| {
        r.get::<_, i64>(0)
    })?;
    let fields = serde_urlencoded::from_str(&format!(
        "title=Check&stage=done&priority=high&cycle_id={id}"
    ))?;
    change(&mut db, "/work/tickets", &fields, "42", false, false)?;
    change(
        &mut db,
        &format!("/work/cycles/{id}"),
        &Fields::new(),
        &owner,
        true,
        true,
    )?;
    let t = rows(&db, "SELECT * FROM tickets WHERE title='Check'", [])?
        .pop()
        .unwrap();
    assert!(t["cycle_id"].is_null() && !t["completed"].is_null());
    Ok(())
}
#[test]
fn isolates_alerts() -> Result<()> {
    let db = database()?;
    db.execute("INSERT INTO tickets(demo,title,stage,priority,due) VALUES(?,'Test','doing','normal',date('now'))",[demo()])?;
    let items = jobs::alerts(&db, "a")?;
    assert!(!items.is_empty());
    jobs::mark(&db, "a", &items)?;
    assert!(jobs::alerts(&db, "a")?.iter().all(|i| i["seen"] == true));
    assert!(jobs::alerts(&db, "b")?.iter().all(|i| i["seen"] == false));
    Ok(())
}
#[test]
fn reporting_filters() -> Result<()> {
    let db = database()?;
    let q = serde_urlencoded::from_str("days=7&tab=commits")?;
    let v = dashboard::data(&db, &q)?;
    assert_eq!(count(&v, "series"), 7);
    assert!(dashboard::data(&db, &serde_urlencoded::from_str("days=999")?).is_err());
    assert!(dashboard::data(&db, &serde_urlencoded::from_str("project=999")?).is_err());
    jobs::capture(&db, today())?;
    jobs::capture(&db, today())?;
    assert_eq!(rows(&db, "SELECT * FROM digests", [])?.len(), 1);
    Ok(())
}
#[test]
fn personal_page_escapes_html() -> Result<()> {
    let v = json!({"path":"/repositories","user":{"login":"dev"},"personal":{"repo":{"full_name":"a/b","description":"<script>test</script>"},"commits":[],"issues":[]}});
    let result = render(v)?;
    let bytes = tokio::runtime::Runtime::new()?
        .block_on(axum::body::to_bytes(result.into_body(), 65536))?;
    let html = std::str::from_utf8(&bytes)?;
    assert!(html.contains("Последние коммиты") && !html.contains("<script>test</script>"));
    Ok(())
}
