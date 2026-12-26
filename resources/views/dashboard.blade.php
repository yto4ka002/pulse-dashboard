@extends('layout')
@section('main')
<section class="heading row">
<div><h1>Обзор команды</h1>
<p class="muted"><span class="dot" style="color:{{ $failed || !$updated ? '#e49742':'#22b68b' }}"></span>
{{ $updated ? 'Обновлено '.date('d.m в H:i',strtotime($updated)).' UTC' : 'Ожидается синхронизация' }}</p></div>
<div class="actions">
<form class="actions" id="filters" method="get" action="/">
<input type="hidden" name="tab" value="{{ $tab }}">
<select name="project" aria-label="Репозиторий">
<option value="0">Все репозитории</option>
@foreach($projects as $p)<option value="{{ $p->id }}" @selected($project===$p->id)>{{ $p->slug }}</option>@endforeach
</select>
<select name="days" aria-label="Период">
@foreach([7,14,30] as $n)<option @selected($days===$n) value="{{ $n }}">{{ $n }} дней</option>@endforeach
</select>
<noscript><button>Применить</button></noscript>
</form>
@if($lead)<form method="post" action="/refresh">@csrf<button>Обновить</button></form>@endif
<a class="btn primary" href="/export?{{ http_build_query(compact('project','days')) }}"><svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 3v12m-5-5 5 5 5-5M4 15v5h16v-5"/></svg>CSV</a><a class="btn" href="/export.pdf?{{ http_build_query(compact('project','days')) }}">PDF ↓</a>
</div></section>

@if($failed)<p class="note orange">Сбой синхронизации. Показаны последние доступные данные.</p>@endif
@php
$cards=[
['Ожидают ревью',$queue->count(),$late ? "От 24 часов · $late" : 'Нет долгих ожиданий','orange','M12 7v5l3 2 M21 12a9 9 0 1 1-18 0 9 9 0 1 1 18 0','queue'],
['До первого ревью',$review,'Медиана за период','blue','M12 12l4-4 M9 2h6 M12 2v3 M20 13a8 8 0 1 1-16 0 8 8 0 1 1 16 0','queue'],
['Слито PR',$merged->count(),'За выбранный период','','M6 7v10 M6 7c0 6 12 3 12 10 M8 5a2 2 0 1 1-4 0 2 2 0 1 1 4 0 M8 19a2 2 0 1 1-4 0 2 2 0 1 1 4 0 M20 19a2 2 0 1 1-4 0 2 2 0 1 1 4 0','merged'],
['Успешность CI',is_null($rate)?'Нет данных':"$rate%","Успешно $passed из $total",'green','M8 12l3 3 5-6 M21 12a9 9 0 1 1-18 0 9 9 0 1 1 18 0','errors']
];
@endphp
<div class="stats">
@foreach($cards as [$name,$value,$hint,$tone,$path,$target])
<a class="card" href="{{ request()->fullUrlWithQuery(['tab'=>$target]) }}#activity">
<div class="row stat">{{ $name }}<span class="icon {{ $tone }}"><svg width="21" height="21" viewBox="0 0 24 24" stroke="currentColor" fill="none" stroke-linecap="round" stroke-width="1.8"><path d="{{ $path }}"/></svg></span></div>
<div class="value" @if($value==='Нет данных') style="font-size:21px" @endif>{{ $value }}</div>
<small @if($loop->first && $late) style="color:#ad600a" @endif>{{ $hint }}</small>
</a>
@endforeach
</div>
<section class="card insights block">
<div><small>Индекс здоровья</small><h2>{{ $score===null?'Нет данных CI':$score.' / 100' }}</h2>
<details><summary>Как рассчитан</summary>Из 100 вычитается 0,6 балла за каждый процент ошибок CI, по 5 баллов за ожидание от суток (до 30) и 10 за сбой обновления.
@foreach($costs as $reason=>$cost)<p>{{ $reason }} · −{{ $cost }}</p>@endforeach</details></div>
<div><small>Сравнение с {{ $before->format('d.m') }} — {{ $start->subDay()->format('d.m') }}</small>
<p>Слияния <b>{{ $delta>0?'+':'' }}{{ $delta }}</b> · было {{ $previous }}</p>
<p>CI <b>{{ $change===null?'нет сравнения':($change>0?'+':'').$change.' п. п.' }}</b></p></div>
<div>@include('heat')</div></section>
<div class="grid">
<section class="card plot">
<div class="row"><h2>Динамика слияний</h2><small class="legend"><i class="dot" style="color:#6156df"></i> Слито PR</small></div>
@include('chart')
</section>
<section class="card plot">
<div class="row"><h2>Запуски CI</h2><small>{{ $total }} всего</small></div>
<div class="ringbox"><div class="ring" style="--ok:{{ $rate??0 }}%;{{ !$total?'background:#e8eaf0':'' }}"><div class="hole"><b>{{ $total ? $rate.'%' : '—' }}</b><small>{{ $total?'успешно':'Нет данных' }}</small></div></div></div>
<div><div class="legend"><i class="dot" style="color:#22b68b"></i>Успешные<b>{{ $passed }}</b></div>
<a class="legend" href="{{ request()->fullUrlWithQuery(['tab'=>'errors']) }}#activity"><i class="dot" style="color:#f47978"></i>С ошибкой<b>{{ $errors->count() }}</b></a></div>
</section>
</div>
<section class="card table" id="activity">
<div class="row top"><div class="tabs">
@foreach(['queue'=>'Очередь ревью','merged'=>'Слияния','errors'=>'Ошибки CI'] as $key=>$label)
<a class="{{ $tab===$key?'active':'' }}" href="{{ request()->fullUrlWithQuery(['tab'=>$key]) }}#activity">{{ $label }} · {{ $$key->count() }}</a>
@endforeach
</div>
<input type="search" id="search" aria-label="Поиск по таблице" placeholder="Поиск по таблице">
</div>
<div class="scroll"><table>
<thead><tr><th>{{ $tab==='errors'?'Процесс':'Запрос на слияние' }}</th><th>Репозиторий</th><th>{{ $tab==='errors'?'Попытка':'Автор' }}</th><th>{{ $tab==='queue'?'Время ожидания':'Дата · UTC' }}</th></tr></thead>
<tbody>
@foreach($$tab as $item)
<tr data-item><td>
@if(!$demo)<a href="{{ $item->url }}" target="_blank" rel="noopener noreferrer">@endif
<span class="muted">#{{ $item->number??$item->run }}</span> &nbsp;{{ $item->title??$item->workflow }} {{ $demo?'':'↗' }}
@if(!$demo)</a>@endif
</td><td>{{ $item->slug }}</td><td>{{ $item->author??$item->attempt }}</td>
<td>@if($tab==='queue')<span class="tag {{ $item->alert['late']?'orange':'blue' }}">{{ $item->alert['age'] }}</span>
@else{{ date('d.m.Y H:i',strtotime($item->merged??$item->finished)) }}@endif</td></tr>
@endforeach
<tr id="empty" @if($$tab->isNotEmpty()) hidden @endif><td colspan="4" class="muted">Нет записей по выбранным условиям</td></tr>
</tbody></table></div></section>
<footer class="muted">Очередь ревью показана на момент последней синхронизации. Период применяется к остальным метрикам.</footer>
@endsection
