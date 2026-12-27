# Pulse на Rust

Для отдельного тестового запуска используйте новый каталог и отдельный том.

```sh
git clone -b rust-backend https://github.com/yto4ka002/pulse-dashboard.git pulse-rust
cd pulse-rust
PULSE_PORT=8081 docker compose -p pulse-rust up -d --build
```

Откройте http://127.0.0.1:8081. Без настроек OAuth локальный режим даёт права руководителя. Не проксируйте его. Для удалённой работы задайте PULSE_DOCKER_LOCAL_ACCESS=false, APP_URL, GITHUB_CLIENT_ID и GITHUB_CLIENT_SECRET в .env. В GitHub OAuth App укажите APP_URL/callback. Для теста на другом порту поменяйте и APP_URL, и callback. В памяти одного процесса хранятся сессии на 8 часов. После перезапуска войдите заново.

TEAM_IDS содержит числовые ID через запятую. PULSE_OWNER_ID задаёт руководителя из команды. GITHUB_PROJECTS перечисляет owner/repo через запятую. Для закрытых командных проектов настройте GITHUB_READ_TOKEN с доступом на чтение. Личные репозитории загружаются по OAuth и не записываются в данные команды.

Сервис scheduler обновляет GitHub каждые 15 минут, сохраняет вчерашний отчёт после 00:05 UTC и при наличии TELEGRAM_BOT_TOKEN и TELEGRAM_CHAT_ID отправляет уведомления. Для тестового запуска оставьте оба поля пустыми. GEMINI_API_KEY и GEMINI_MODEL включают анализ числовых показателей. DASHBOARD_DEMO=true включает демонстрационный режим без входа, только для локального теста.

## Переход с Laravel

Ветка main содержит предыдущую реализацию. Сначала сделайте резервную копию SQLite с помощью SQLite backup и сохраните настройки .env отдельно. В новых версиях Compose обе реализации используют /var/lib/pulse/database.sqlite. Версии со старым bind mount хранят файл в database/database.sqlite. Не запускайте два планировщика на одной базе. Проверяйте копию в отдельном томе. Файлы .env, SQLite и ключи в образ не входят. Не удаляйте рабочий том.

## Без Docker

Понадобятся стабильный Rust с Cargo и компилятор C. Для PDF на Linux установите fonts-dejavu-core или задайте PULSE_FONT с путём к TTF. Выполните cargo test --locked, cargo build --locked и node smoke.mjs (Node с node:sqlite). Для проверки старых данных можно передать путь к базе первым аргументом smoke.mjs. Тест копирует таблицы в отдельный файл. На Windows запускайте из PowerShell.

Локальные параметры задаются в .env. Для запуска на 127.0.0.1:8000 без OAuth укажите PULSE_LOCAL_ACCESS=true. Команды cargo run, cargo run -- sync, cargo run -- scheduler и cargo run -- check запускают веб-сервер, синхронизацию, планировщик и проверку схемы соответственно. По умолчанию используется pulse.sqlite.
