@extends('layout')
@section('main')
<section class="card center">
<h1>Доступ к команде</h1>
<p>Войдите с аккаунтом GitHub, который руководитель добавил в список участников.</p>
@if(config('dashboard.client') && config('dashboard.secret'))
<a class="btn primary" href="/login">Войти через GitHub →</a>
@else
<p>Для входа укажите параметры GitHub OAuth в настройках сервера.</p>
@endif
</section>
@endsection
