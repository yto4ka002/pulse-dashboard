@extends('layout')
@section('main')
@php($selected=request()->integer('cycle'))
<div class="heading row"><div><h1>Доска задач</h1><p>Перетащите карточку или откройте её для редактирования.</p></div>
<div class="actions"><form id="filters"><select name="cycle" aria-label="Спринт"><option value="0">Все спринты</option>@foreach($cycles as $s)<option value="{{ $s->id }}" @selected($selected===$s->id)>{{ $s->title }}</option>@endforeach</select></form>
<button class="primary" data-open="new">+ Задача</button></div></div>
@include('ticket',['t'=>null])
<div class="lanes">
@foreach(App\Workspace::STAGES as $key=>$name)
@php($group=$tickets->when($selected,fn($c)=>$c->where('cycle_id',$selected))->where('stage',$key))
<section class="lane" data-stage="{{ $key }}"><div class="row"><h2>{{ $name }}</h2><span class="tag">{{ $group->count() }}</span></div>
@foreach($group as $t)
<button class="ticket" draggable="true" id="ticket-{{ $t->id }}" data-open="edit{{ $t->id }}">
<span class="row"><small>#{{ $t->id }}</small><span class="tag {{ ['high'=>'red','normal'=>'blue','low'=>'green'][$t->priority] }}">{{ App\Workspace::PRIORITIES[$t->priority] }}</span></span>
<strong>{{ $t->title }}</strong>
<span class="row"><small>{{ $people->get($t->owner)?->login??'Не назначено' }}</small>
@if($t->due)<small class="{{ $t->due<today()->toDateString()&&$key!=='done'?'red tag':'' }}">{{ date('d.m',strtotime($t->due)) }}</small>@endif</span>
</button>
@include('ticket')
@endforeach
<button class="quiet" data-open="new" data-newstage="{{ $key }}">+ Добавить</button>
</section>
@endforeach
</div>
@endsection
