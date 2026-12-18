<!doctype html>
<html lang="ru">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Pulse · Инженерный дашборд</title>
<link rel="stylesheet" href="/pulse.css">
<script defer src="/pulse.js"></script>
</head>
<body>
<header><nav class="wrap">
<a href="/" class="brand"><svg class="logo" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12h5l4-9 4 18 4-9h5"/></svg>Pulse</a>
@yield('nav')
</nav></header>
<main class="wrap">@yield('main')</main>
</body>
</html>
