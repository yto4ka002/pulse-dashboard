@extends('layout')
@section('main')
<section class="heading row">
    <div><h1>Мои репозитории</h1><p class="muted">Проекты из вашего GitHub. Выбор виден только вам.</p></div>
    <a class="btn" href="/">Обзор команды</a>
</section>
@if($login)
    <section class="card block"><h2>Подключите репозитории</h2>
    <p>Войдите ещё раз, чтобы загрузить список проектов своего аккаунта.</p>
    <div class="actions"><a class="btn primary" href="/login">Войти через GitHub</a></div></section>
@else
    @if($error)<p class="note orange">{{ $error }}</p>@endif
    @if($repo)
        @php($base = 'https://github.com/'.$repo['full_name'])
        <section class="card block repo-info">
            <div class="row"><a class="btn" href="/repositories?page={{ $page }}">← К списку</a>
            <a class="btn primary" href="{{ $base }}" target="_blank" rel="noopener noreferrer">GitHub ↗</a></div>
            <h2>{{ $repo['full_name'] }}</h2>
            <p>{{ $repo['description'] }}</p>
            <div class="actions"><span class="tag blue">{{ $repo['default_branch'] }}</span>
            <span>{{ $repo['language'] ?? '—' }}</span><span>★ {{ $repo['stargazers_count'] }}</span>
            <span>Форки · {{ $repo['forks_count'] }}</span><span>Открытые задачи и PR · {{ $repo['open_issues_count'] }}</span></div>
        </section>
        <div class="repo-grid">
            <section class="card repo-info"><h2>Последние коммиты</h2>
            @forelse($commits as $item)
                <a class="repo-entry" href="{{ $base }}/commit/{{ $item['sha'] }}" target="_blank" rel="noopener noreferrer">
                <strong>{{ Str::before($item['commit']['message'], "\n") }}</strong><br>
                <small>{{ substr($item['sha'],0,7) }} · {{ $item['commit']['author']['name'] }} · {{ substr($item['commit']['author']['date'],0,10) }}</small></a>
            @empty
                @unless($error)<p class="muted">В этой ветке пока нет коммитов.</p>@endunless
            @endforelse
            </section>
            <section class="card repo-info"><h2>Открытые задачи и PR</h2>
            @forelse($issues as $item)
                <a class="repo-entry" href="{{ $base }}/{{ isset($item['pull_request'])?'pull':'issues' }}/{{ $item['number'] }}" target="_blank" rel="noopener noreferrer">
                <strong>{{ $item['title'] }}</strong><br>
                <small>{{ isset($item['pull_request'])?'PR':'Задача' }} #{{ $item['number'] }} · {{ $item['user']['login'] ?? '—' }}</small></a>
            @empty
                @unless($error)<p class="muted">Открытых задач и PR нет.</p>@endunless
            @endforelse
            </section>
        </div>
    @else
        <p class="muted">Сначала недавно обновлённые. Приватные проекты видны, только если GitHub предоставил к ним доступ.</p>
        <div class="repo-grid">
        @foreach($projects as $project)
            <a class="card repo-info repo-link" href="/repositories?page={{ $page }}&amp;repo={{ $project['id'] }}">
                <small>{{ $project['private']?'Приватный':'Публичный' }}{{ $project['archived']?' · Архив':'' }}</small>
                <h2>{{ $project['full_name'] }}</h2>
                <p>{{ Str::limit($project['description'] ?? '', 140) }}</p>
                <div class="actions"><span class="tag blue">{{ $project['language'] ?? '—' }}</span>
                <span>★ {{ $project['stargazers_count'] }}</span><small class="push">{{ substr($project['pushed_at'] ?? '',0,10) }}</small></div>
            </a>
        @endforeach
        </div>
        @if(!$projects && !$error)<p>GitHub не вернул доступных репозиториев.</p>@endif
        <div class="actions">
            @if($page>1)<a class="btn" href="/repositories?page={{ $page-1 }}">← Назад</a>@endif
            @if($next)<a class="btn" href="/repositories?page={{ $page+1 }}">Далее →</a>@endif
        </div>
    @endif
@endif
@endsection
