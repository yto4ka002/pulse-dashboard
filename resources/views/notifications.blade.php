@extends('layout')
@section('main')
<div class="heading row"><h1>Уведомления</h1><form action="/read" method="post">@csrf<button>Отметить все прочитанными</button></form></div>
@forelse($alerts as $alert)
<a class="card row entry" href="{{ $alert['link'] }}"><div><small>{{ $alert['label'] }}</small><p>{{ $alert['text'] }}</p></div><span class="tag {{ $alert['seen']?'':'blue' }}">{{ $alert['seen']?'Прочитано':'Новое' }}</span></a>
@empty<p>Сейчас нет уведомлений.</p>@endforelse
@endsection
