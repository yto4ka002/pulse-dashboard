use super::*;
pub fn download(d: &V, pdf: bool) -> Result<Response> {
    let mut rows = vec![
        vec![
            "Репозиторий",
            "Дней",
            "Очередь",
            "От 24 ч",
            "Медиана ревью",
            "Слито PR",
            "Успешные CI",
            "Ошибки CI",
            "Успех CI (%)",
        ]
        .into_iter()
        .map(String::from)
        .collect::<Vec<_>>(),
        vec![
            text(d, "slug").into(),
            d["days"].to_string(),
            count(d, "queue").to_string(),
            d["late"].to_string(),
            text(d, "review").into(),
            count(d, "merged").to_string(),
            d["passed"].to_string(),
            count(d, "errors").to_string(),
            if d["rate"].is_null() {
                "Нет данных".into()
            } else {
                d["rate"].to_string()
            },
        ],
        vec!["Коммиты за период".into(), count(d, "commits").to_string()],
    ];
    for a in d["authors"].as_array().context("authors")? {
        rows.push(vec![
            format!("'@{}", a[0].as_str().unwrap_or("")),
            a[1].to_string(),
        ]);
    }
    rows.push(vec!["Дата (UTC)".into(), "Слито PR".into()]);
    for day in d["series"].as_array().context("series")? {
        rows.push(vec![text(day, "day").into(), day["merged"].to_string()]);
    }
    if !pdf {
        let mut csv = String::from("\u{feff}");
        for row in rows {
            csv += &row
                .iter()
                .map(|s| {
                    format!(
                        "\"{}{}\"",
                        if s.starts_with(['=', '+', '-', '@']) {
                            "'"
                        } else {
                            ""
                        },
                        s.replace('"', "\"\"")
                    )
                })
                .collect::<Vec<_>>()
                .join(";");
            csv += "\r\n";
        }
        return Ok((
            [
                ("content-type", "text/csv; charset=utf-8"),
                ("content-disposition", "attachment; filename=pulse.csv"),
            ],
            csv,
        )
            .into_response());
    }
    use printpdf::*;
    let (doc, page, layer) = PdfDocument::new("Pulse", Mm(210.), Mm(297.), "Pulse");
    let font = doc.add_external_font(std::fs::File::open(setting(
        "PULSE_FONT",
        if cfg!(windows) {
            r"C:\Windows\Fonts\arial.ttf"
        } else {
            "/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf"
        },
    ))?)?;
    let mut lines = vec!["Pulse   /   Обзор команды".to_string()];
    for (k, v) in rows[0].iter().zip(&rows[1]) {
        lines.push(format!("{k}    {v}"));
    }
    for row in rows.iter().skip(2) {
        lines.push(row.join("    "));
    }
    for (i, chunk) in lines.chunks(45).enumerate() {
        let (p, l) = if i == 0 {
            (page, layer)
        } else {
            doc.add_page(Mm(210.), Mm(297.), "Pulse")
        };
        let view = doc.get_page(p).get_layer(l);
        for (j, s) in chunk.iter().enumerate() {
            view.use_text(
                s,
                if j == 0 && i == 0 { 15. } else { 10. },
                Mm(15.),
                Mm(278. - j as f32 * 6.),
                &font,
            );
        }
    }
    Ok((
        [
            ("content-type", "application/pdf"),
            ("content-disposition", "attachment; filename=pulse.pdf"),
        ],
        doc.save_to_bytes()?,
    )
        .into_response())
}
