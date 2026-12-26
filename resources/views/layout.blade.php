<!doctype html>
<html lang="ru"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Pulse · Инженерный дашборд</title>
<link rel="stylesheet" href="/pulse.css"><link rel="stylesheet" href="/workspace.css">
<script>try{document.documentElement.dataset.theme=localStorage.getItem('pulse-theme')||'light'}catch{}</script>
<script defer src="/pulse.js"></script><script defer src="/workspace.js"></script>
</head>
@php $inside=isset($projects)||isset($tickets); @endphp
<body class="{{ $inside?'workspace':'' }}">
@if($inside)
@php
$menu=[''=>'Обзор','board'=>'Доска','sprints'=>'Спринты','calendar'=>'Календарь','team'=>'Команда','notifications'=>'Уведомления','reports'=>'Отчёты','history'=>'Журнал'];
$icons=['M3 3h7v7H3z M14 3h7v7h-7z M3 14h7v7H3z M14 14h7v7h-7z','M3 4h18v16H3z M9 4v16 M15 4v16','M21 12a9 9 0 1 1-9-9 M12 12l9-9 M16 3h5v5','M3 5h18v16H3z M7 3v5 M17 3v5 M3 11h18','M15 8a4 4 0 1 1-8 0 4 4 0 0 1 8 0 M3 21v-2a8 6 0 0 1 16 0v2 M18 5q6 4 0 7','M4 17h16l-2-3V9a6 6 0 0 0-12 0v5z M10 20h4','M4 3h16v18H4z M8 16v-3 M12 16V7 M16 16v-6','M3 12a9 9 0 1 0 2-6L3 9 M3 4v5h5 M12 7v5l4 2'];
if (!config('dashboard.demo') && !App\Workspace::localAccess()) {
    $menu['repositories']='Мои репозитории';
    $icons[]='M5 4a2 2 0 0 1 2-2h12v16H7a2 2 0 0 0 0 4h12M5 4v16M9 6h6';
}
$unread=App\Bulletin::items(App\Workspace::actor())->where('seen',false)->count();
@endphp
<aside id="rail"><a class="brand" href="/"><svg class="logo" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12h5l4-9 4 18 4-9h5"/></svg>Pulse</a>
<small>РАБОЧЕЕ ПРОСТРАНСТВО</small>
@foreach($menu as $path=>$title)
<a class="navitem {{ request()->is($path?:'/')?'current':'' }}" href="/{{ $path }}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" stroke-linecap="round"><path d="{{ $icons[$loop->index] }}"/></svg>{{ $title }}@if($path==='notifications'&&$unread)<b class="push">{{ $unread }}</b>@endif</a>
@endforeach
<div class="railfoot">Pulse · Engineering<br><small>Время в UTC</small></div></aside>
<header><nav class="wrap"><button id="menu" aria-label="Меню">☰</button><button id="find">Поиск <kbd>Ctrl K</kbd></button>
@if(config('dashboard.demo') || App\Workspace::localAccess())
<span class="push tag blue">{{ config('dashboard.demo')?'Демо':'GitHub · локально' }}</span>
@else
@php($account = App\Workspace::members()->get(App\Workspace::actor()))
<a href="/team#member-{{ $account->github }}" class="push tag blue pulse-account" title="GitHub ID {{ $account->github }}">
    <span>{{ $account->login }}</span> · {{ $account->role === 'lead' ? 'Руководитель' : 'Разработчик' }}
</a>
@endif
<button id="theme" title="Сменить тему" aria-label="Сменить тему">◐</button>
@if(!config('dashboard.demo')&&!App\Workspace::localAccess())<form action="/logout" method="post">@csrf<button>Выйти</button></form>@endif
</nav></header>
<dialog id="finder"><div class="row"><input type="search" placeholder="Задачи, проекты, люди, PR…" aria-label="Глобальный поиск" maxlength="100"><button data-close>Esc</button></div><div id="results"></div></dialog>
@endif
<main class="wrap">
@if(session('notice'))<p class="note blue">{{ session('notice') }}</p>@endif
@if($errors instanceof Illuminate\Support\ViewErrorBag && $errors->any())<p class="note red">Проверьте поля формы. {{ $errors->first() }}</p>@endif
@yield('main')</main></body></html>
