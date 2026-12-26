@extends('layout')
@section('main')
<div class="heading row"><h1>Спринты</h1></div>
@if($manager)<form class="card actions block" method="post" action="/work/cycles">@csrf<label>Название<input required name="title" maxlength="110" placeholder="Новый спринт"></label><label>Начало<input required type="date" name="starts" value="{{ today()->toDateString() }}"></label><label>Конец<input required type="date" name="ends" value="{{ today()->addDays(13)->toDateString() }}"></label><button class="primary">Создать</button></form>@endif
@forelse($cycles as $s)
@php
$list=$tickets->where('cycle_id',$s->id);
$count=$list->count();
$done=$list->where('stage','done')->count();
$percent=$count?round(100*$done/$count):0;
@endphp
<article class="card block" id="cycle-{{ $s->id }}"><div class="row"><h2>{{ $s->title }}</h2><span class="tag blue">{{ $s->starts>date('Y-m-d')?'Запланирован':($s->ends<date('Y-m-d')?'Завершён':'Активен') }}</span></div>
<p class="muted">{{ $s->starts }} — {{ $s->ends }}</p>
<progress max="100" value="{{ $percent }}"></progress>
<div class="row"><b>{{ $done }} из {{ $count }} задач · {{ $percent }}%</b><a class="btn" href="/board?cycle={{ $s->id }}">На доску →</a></div>
@if($manager)<details><summary>Изменить спринт</summary><form method="post" class="actions" action="/work/cycles/{{ $s->id }}">@csrf<input required name="title" value="{{ $s->title }}"><input type="date" name="starts" required value="{{ $s->starts }}"><input type="date" name="ends" required value="{{ $s->ends }}"><button>Сохранить</button></form>@include('remove',['path'=>'cycles/'.$s->id])</details>@endif
</article>@empty<p>Создайте первый спринт, чтобы распределить задачи.</p>@endforelse
@endsection
