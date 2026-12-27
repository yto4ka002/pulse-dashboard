use super::*;
fn percent(ok: usize, total: usize) -> Option<f64> {
    (total > 0).then(|| (1000. * ok as f64 / total as f64).round() / 10.)
}
fn median(mut times: Vec<i64>) -> String {
    times.sort_unstable();
    let n = times.len();
    if n == 0 {
        return "Нет данных".into();
    }
    let m = (times[n / 2] + times[(n - 1) / 2] + 60) / 120;
    format!("{} ч {} мин", m / 60, m % 60)
}
pub fn data(db: &Connection, q: &Fields) -> Result<V> {
    let days = if q.contains_key("days") {
        field(q, "days").parse::<u64>().context("missing")?
    } else {
        14
    };
    let project = field(q, "project").parse::<i64>().unwrap_or_default();
    let tab = q
        .get("tab")
        .map(String::as_str)
        .unwrap_or(if demo() { "queue" } else { "commits" });
    ensure!(
        matches!(days, 7 | 14 | 30) && matches!(tab, "queue" | "commits" | "errors" | "merged"),
        "missing"
    );
    let projects = rows(
        db,
        "SELECT projects.* FROM projects JOIN scope USING(id) ORDER BY projects.slug",
        [],
    )?;
    let selected = projects
        .iter()
        .filter(|p| project == 0 || p["id"] == project)
        .collect::<Vec<_>>();
    ensure!(project == 0 || !selected.is_empty(), "missing");
    let failed = selected.iter().any(|r| r["failed"] == 1);
    let updated = selected
        .iter()
        .filter_map(|r| r["synced_at"].as_str())
        .min();
    let start = today() - Days::new(days - 1);
    let before = start - Days::new(days);
    let query = |table: &str, order: &str| {
        rows(
            db,
            &format!(
                "SELECT t.*,s.slug FROM {table} t JOIN scope s ON s.id=t.project_id WHERE ?1=0 OR s.id=?1 ORDER BY {order}"
            ),
            [project],
        )
    };
    let history = query("git_commits", "committed_at DESC,t.id")?;
    let runs = query("runs", "finished DESC")?;
    let pulls = query("pulls", "opened")?;
    let a = start.to_string();
    let b = before.to_string();
    let recent = |v: &V, k: &str| text(v, k) >= a.as_str();
    let prior = |v: &V, k: &str| text(v, k) >= b.as_str() && !recent(v, k);
    let commits = history
        .iter()
        .filter(|v| recent(v, "committed_at"))
        .collect::<Vec<_>>();
    let mut authors = HashMap::new();
    for c in &commits {
        *authors.entry(text(c, "author")).or_insert(0) += 1;
    }
    let mut authors = authors.into_iter().collect::<Vec<_>>();
    authors.sort_by_key(|(name, n)| (-*n, *name));
    let queue = pulls
        .iter()
        .filter(|p| p["waiting"] == 1)
        .collect::<Vec<_>>();
    let late = queue
        .iter()
        .filter(|p| {
            text(p, "opened")
                <= (Utc::now() - chrono::Duration::days(1))
                    .format("%F %T")
                    .to_string()
                    .as_str()
        })
        .count();
    let mut merged = pulls
        .iter()
        .filter(|p| recent(p, "merged"))
        .collect::<Vec<_>>();
    merged.sort_by_key(|p| std::cmp::Reverse(text(p, "merged")));
    let previous = pulls.iter().filter(|p| prior(p, "merged")).count();
    let review = median(
        pulls
            .iter()
            .filter(|p| recent(p, "opened"))
            .filter_map(|p| {
                let parse = |k| chrono::NaiveDateTime::parse_from_str(text(p, k), "%F %T").ok();
                Some((parse("reviewed")? - parse("opened")?).num_seconds().max(0))
            })
            .collect(),
    );
    let errors = runs
        .iter()
        .filter(|r| recent(r, "finished") && r["result"] == "failure")
        .collect::<Vec<_>>();
    let total = runs.iter().filter(|r| recent(r, "finished")).count();
    let passed = total - errors.len();
    let rate = percent(passed, total);
    let old = runs
        .iter()
        .filter(|r| prior(r, "finished"))
        .collect::<Vec<_>>();
    let change = percent(
        old.iter().filter(|r| r["result"] == "success").count(),
        old.len(),
    )
    .zip(rate)
    .map(|(prev, now)| ((now - prev) * 10.).round() / 10.);
    let score = rate.map(|r| {
        100 - ((100. - r) * 0.6).round() as i32
            - (late * 5).min(30) as i32
            - if failed { 10 } else { 0 }
    });
    let heat = (0..56)
        .rev()
        .map(|offset| {
            let day = (today() - Days::new(offset)).to_string();
            let n = history
                .iter()
                .filter(|c| text(c, "committed_at").starts_with(&day))
                .count();
            let prs = pulls
                .iter()
                .filter(|p| text(p, "merged").starts_with(&day))
                .count();
            json!({"day":day,"n":if demo(){prs}else{n},"merged":prs})
        })
        .collect::<Vec<_>>();
    let series = &heat[56 - days as usize..];
    let peak = series
        .iter()
        .filter_map(|r| r["n"].as_u64())
        .max()
        .unwrap_or(1)
        .max(1);
    Ok(
        json!({"projects":projects,"project":project,"slug":if project==0{"Все"}else{text(selected[0],"slug")},"days":days,"tab":tab,"start":a,"before":b,"failed":failed,"updated":updated,"commits":commits,"authors":authors,"queue":queue,"late":late,"merged":merged,"previous":previous,"review":review,"errors":errors,"total":total,"passed":passed,"rate":rate,"change":change,"score":score,"heat":heat,"series":series,"peak":peak}),
    )
}
pub fn search(db: &Connection, q: &str) -> Result<V> {
    ensure!(!q.is_empty() && q.chars().count() <= 100, "invalid");
    let mut found = vec![];
    for (link, title) in MENU {
        if title.to_lowercase().contains(&q.to_lowercase()) {
            found.push(json!({"text":title,"link":link}));
        }
    }
    let matches=rows(db,"SELECT login AS text,'/team#member-'||github AS link FROM people WHERE demo=?1 AND state!='blocked'
 UNION ALL SELECT 'Задача #'||id||' · '||title,'/board#ticket-'||id FROM tickets WHERE demo=?1
 UNION ALL SELECT 'Спринт · '||title,'/sprints#cycle-'||id FROM cycles WHERE demo=?1
 UNION ALL SELECT day||' · '||title,'/calendar?month='||substr(day,1,7)||'#event-'||id FROM agenda WHERE demo=?1
 UNION ALL SELECT slug,'/?project='||id FROM scope
 UNION ALL SELECT 'PR #'||number||' · '||title,'https://github.com/'||s.slug||'/pull/'||number FROM pulls p JOIN scope s ON p.project_id=s.id WHERE waiting OR merged IS NOT NULL",[demo()])?;
    found.extend(
        matches
            .into_iter()
            .filter(|r| text(r, "text").to_lowercase().contains(&q.to_lowercase()))
            .take(24 - found.len()),
    );
    Ok(json!(found))
}
pub fn workspace(db: &Connection, path: &str, q: &Fields, v: &mut V) -> Result<()> {
    v["people"]=json!(rows(db,"SELECT *,CASE WHEN github=? THEN 'lead' ELSE role END AS role,
 (SELECT count(*) FROM git_commits WHERE github_id=github AND project_id IN (SELECT id FROM scope)) AS commits,
 (SELECT count(*) FROM pulls WHERE author=login AND merged IS NOT NULL AND project_id IN (SELECT id FROM scope)) AS prs,
 (SELECT count(*) FROM tickets WHERE owner=github AND stage='done' AND tickets.demo=people.demo) AS done,
 (SELECT count(*) FROM tickets WHERE owner=github AND stage!='done' AND tickets.demo=people.demo) AS tasks
 FROM people WHERE demo=? AND state!='blocked' ORDER BY login",params![leader(db)?,demo()])?);
    if path == "/team" {
        let history = rows(
            db,
            "SELECT github_id, committed_at, sha, subject, slug FROM git_commits JOIN scope ON scope.id=project_id ORDER BY committed_at DESC",
            [],
        )?;
        let pulls = rows(
            db,
            "SELECT author, merged, number, title, slug FROM pulls JOIN scope ON scope.id=project_id ORDER BY opened DESC",
            [],
        )?;
        for person in v["people"].as_array_mut().context("people")? {
            let mine: Vec<_> = history
                .iter()
                .filter(|c| c["github_id"] == person["github"])
                .collect();
            let work: Vec<_> = pulls
                .iter()
                .filter(|p| p["author"] == person["login"])
                .collect();
            person["history"] = json!(mine.iter().take(5).collect::<Vec<_>>());
            person["work"] = json!(work.iter().take(5).collect::<Vec<_>>());
            person["activity"] = json!(
                (0..56)
                    .rev()
                    .map(|offset| {
                        let day = (today() - Days::new(offset)).to_string();
                        let amount = if demo() {
                            work.iter()
                                .filter(|p| text(p, "merged").starts_with(&day))
                                .count()
                        } else {
                            mine.iter()
                                .filter(|c| text(c, "committed_at").starts_with(&day))
                                .count()
                        };
                        json!([day, amount])
                    })
                    .collect::<Vec<_>>()
            );
        }
    }
    v["cycles"] = json!(rows(
        db,
        "SELECT c.*,count(t.id) AS total,coalesce(sum(t.stage='done'),0) AS done FROM cycles c LEFT JOIN tickets t ON c.id=t.cycle_id AND t.demo=c.demo WHERE c.demo=? GROUP BY c.id ORDER BY starts DESC",
        [demo()]
    )?);
    v["tickets"] = json!(rows(
        db,
        "SELECT t.*,p.login,c.title AS cycle FROM tickets t LEFT JOIN people p ON p.github=t.owner AND p.demo=t.demo LEFT JOIN cycles c ON c.id=t.cycle_id AND c.demo=t.demo WHERE t.demo=? ORDER BY t.id DESC",
        [demo()]
    )?);
    match path {
        "/board" => v["selected"] = json!(field(q, "cycle").parse::<i64>().unwrap_or_default()),
        "/history" => {
            v["journal"] = json!(rows(
                db,
                "SELECT j.*,coalesce(p.login,j.actor) AS name FROM journal j LEFT JOIN people p ON j.actor=p.github AND p.demo=j.demo WHERE j.demo=? ORDER BY j.id DESC LIMIT 200",
                [demo()]
            )?)
        }
        "/reports" => {
            jobs::capture(db, today())?;
            v["reports"] = json!(rows(
                db,
                "SELECT * FROM digests WHERE demo=? ORDER BY day DESC LIMIT 31",
                [demo()]
            )?);
        }
        "/calendar" => {
            use chrono::{Datelike, Months};
            let month = q
                .get("month")
                .cloned()
                .unwrap_or_else(|| today().format("%Y-%m").to_string());
            ensure!(month.len() == 7 && month.starts_with("20"), "missing");
            let first =
                NaiveDate::parse_from_str(&format!("{month}-01"), "%F").context("missing")?;
            let next = first + Months::new(1);
            v["month"] = json!(month);
            v["prev"] = json!((first - Months::new(1)).format("%Y-%m").to_string());
            v["next"] = json!(next.format("%Y-%m").to_string());
            v["blank"] = json!(first.weekday().num_days_from_monday());
            v["dates"] = json!(
                first
                    .iter_days()
                    .take_while(|d| *d < next)
                    .map(|d| d.to_string())
                    .collect::<Vec<_>>()
            );
            v["events"] = json!(rows(
                db,
                "SELECT * FROM agenda WHERE demo=? AND substr(day,1,7)=? ORDER BY day,time",
                params![demo(), month]
            )?);
        }
        _ => {}
    }
    Ok(())
}
#[test]
fn metrics() {
    assert_eq!(median(vec![60, 180, 120, 240]), "0 ч 3 мин");
    assert_eq!(percent(0, 0), None);
    assert_eq!(percent(2, 3), Some(66.7));
}
