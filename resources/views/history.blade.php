@extends('layout')
@section('main')
<div class="heading row"><h1>Журнал действий</h1><small>Последние 200 событий</small></div>
@forelse($journal as $event)
<div class="card entry"><small>{{ $event->created_at }} UTC · {{ $people->get($event->actor)?->login??'#'.$event->actor }}</small><p>{{ $event->message }}</p></div>
@empty<p class="card">Изменения задач, встреч, спринтов и ролей появятся здесь.</p>@endforelse
@endsection
