<?php

return [
    'container' => env('PULSE_CONTAINER', false),
    'local_access' => env('PULSE_LOCAL_ACCESS', false),
    'gemini' => env('GEMINI_API_KEY'),
    'model' => env('GEMINI_MODEL', 'gemini-3.1-flash-lite'),
    'bot' => env('TELEGRAM_BOT_TOKEN'),
    'chat' => env('TELEGRAM_CHAT_ID'),
    'demo' => env('DASHBOARD_DEMO', false),
    'members' => array_values(array_filter(array_map('trim', explode(',', env('TEAM_IDS', ''))))),
    'lead' => env('LEAD_ID'),
    'owner' => trim((string) env('PULSE_OWNER_ID', '')),
    'client' => env('GITHUB_CLIENT_ID'),
    'secret' => env('GITHUB_CLIENT_SECRET'),
    'token' => env('GITHUB_READ_TOKEN'),
    'projects' => array_filter(array_map('trim', explode(',', env('GITHUB_PROJECTS', '')))),
];
