@extends('layout')
@section('main')
<div class="heading row"><h1>Календарь</h1><div class="actions"><a class="btn" href="?month={{ $first->subMonth()->format('Y-m') }}">←</a><b>{{ $first->locale('ru')->translatedFormat('F Y') }}</b><a class="btn" href="?month={{ $first->addMonth()->format('Y-m') }}">→</a><a href="/calendar" class="btn">Сегодня</a></div></div>
@if($manager)
<form class="card actions block" method="post" action="/work/agenda">@csrf
<label>Событие<input name="title" maxlength="110" required placeholder="Название"></label>
<label>Тип<select name="kind"><option value="meeting">Встреча</option><option value="release">Релиз</option></select></label>
<label>Дата<input type="date" name="day" required value="{{ $first->isCurrentMonth()?today()->toDateString():$first->toDateString() }}"></label>
<label>Время UTC<input type="time" name="time" required value="10:00"></label><button class="primary">Добавить</button></form>
@endif
<div class="card scroll"><div class="month">
@foreach(['Пн','Вт','Ср','Чт','Пт','Сб','Вс'] as $name)<b>{{ $name }}</b>@endforeach
@for($i=1;$i<$first->dayOfWeekIso;$i++)<div></div>@endfor
@for($i=0;$i<$first->daysInMonth;$i++)
@php($date=$first->addDays($i))
<div class="day {{ $date->isToday()?'today':'' }}"><b>{{ $date->day }}</b>
@foreach($events->where('day',$date->toDateString()) as $event)
<a class="{{ $event->kind==='meeting'?'blue':'green' }}" href="#event-{{ $event->id }}">{{ $event->time }} {{ $event->title }}</a>
@endforeach
@foreach($tickets->where('due',$date->toDateString()) as $t)<a class="{{ $t->stage==='done'?'green':'orange' }}" href="/board#ticket-{{ $t->id }}">#{{ $t->id }} {{ $t->title }}</a>@endforeach
</div>@endfor
</div></div>
@foreach($events->filter(fn($e)=>str_starts_with($e->day,$first->format('Y-m'))) as $e)
<div class="card row entry" id="event-{{ $e->id }}"><div><small>{{ $e->kind==='meeting'?'Встреча':'Релиз' }} · {{ $e->day }} {{ $e->time }} UTC</small><h2>{{ $e->title }}</h2></div>
@if($manager)<div class="actions"><button data-open="eventEdit{{ $e->id }}">Изменить</button>@include('remove',['path'=>'agenda/'.$e->id])</div>
<dialog id="eventEdit{{ $e->id }}"><form method="post" class="stack" action="/work/agenda/{{ $e->id }}">@csrf
<div class="row"><h2>Событие</h2><button type="button" data-close>×</button></div>
<label>Название<input name="title" required maxlength="110" value="{{ $e->title }}"></label>
<label>Тип<select name="kind"><option value="meeting">Встреча</option><option value="release" @selected($e->kind==='release')>Релиз</option></select></label>
<label>Дата<input type="date" name="day" required value="{{ $e->day }}"></label>
<label>Время UTC<input type="time" name="time" required value="{{ $e->time }}"></label>
<button class="primary">Сохранить</button></form></dialog>@endif</div>
@endforeach
@endsection
