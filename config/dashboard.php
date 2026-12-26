<?php

return [
    'bot' => env('TELEGRAM_BOT_TOKEN'),
    'chat' => env('TELEGRAM_CHAT_ID'),
    'demo' => env('DASHBOARD_DEMO', false),
    'members' => array_values(array_filter(array_map('trim', explode(',', env('TEAM_IDS', ''))))),
    'lead' => env('LEAD_ID'),
    'client' => env('GITHUB_CLIENT_ID'),
    'secret' => env('GITHUB_CLIENT_SECRET'),
    'token' => env('GITHUB_READ_TOKEN'),
    'projects' => array_filter(array_map('trim', explode(',', env('GITHUB_PROJECTS', '')))),
];
