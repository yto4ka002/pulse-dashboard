@extends('layout')
@section('main')
<div class="heading row"><h1>Команда</h1><span>{{ $people->count() }} в списке</span></div>
@if($manager)
<form action="/members" method="post" class="card actions block">@csrf
<label>Числовой ID GitHub<input name="github" required pattern="[1-9][0-9]{0,14}" inputmode="numeric"></label>
<label>Роль<select name="role"><option value="developer">Разработчик</option><option value="lead">Руководитель</option></select></label>
<button class="primary">+ Пригласить</button>
<small>{{ config('dashboard.demo')?'В демо участник добавляется сразу.':'Вход по приглашению через '.url('/login') }}</small></form>
@endif
<div class="profiles">
@foreach($people as $p)
@php
$mine=$tickets->where('owner',$p->github);
$own=$history->where('github_id',$p->github);
$work=$pulls->where('author',$p->login);
@endphp
<article class="card" id="member-{{ $p->github }}">
<div class="actions"><span class="avatar">{{ mb_strtoupper(mb_substr($p->login,0,2)) }}</span>
<div><h2>{{ $p->login }}</h2><small>{{ $p->role==='lead'?'Руководитель':'Разработчик' }} · {{ $p->state==='invited'?'Приглашён':'#'.$p->github }}</small></div></div>
<div class="row numbers"><span><b>{{ $mine->count() }}</b>Задач</span><span><b>{{ $mine->where('stage','done')->count() }}</b>Готово</span><span><b>{{ $own->count() }}</b>Коммитов за 60 д.</span><span><b>{{ $work->whereNotNull('merged')->count() }}</b>Слито PR</span></div>
@if(!config('dashboard.demo'))
@include('heat',['unit'=>'Коммиты','activity'=>$own->countBy(fn($commit)=>substr($commit->committed_at,0,10))])
@else
@include('heat',['activity'=>$work->whereNotNull('merged')->countBy(fn($pr)=>substr($pr->merged,0,10))])
@endif
<details><summary>Активность и задачи</summary>
@foreach($mine as $t)<a class="line" href="/board#ticket-{{ $t->id }}">{{ $t->title }} · {{ App\Workspace::STAGES[$t->stage] }}</a>@endforeach
@foreach($work->take(5) as $pr)<p class="line">PR #{{ $pr->number }} · {{ $pr->title }}</p>@endforeach
@foreach($own->take(5) as $c)<p class="line">{{ substr($c->sha,0,7) }} · {{ $c->subject }}</p>@endforeach
@if($own->isEmpty()&&$work->isEmpty()&&$mine->isEmpty())<p>Пока нет активности</p>@endif
</details>
@if($manager&&!in_array($p->github,[App\Workspace::actor(),App\Workspace::adminId()],true))
<form class="actions" method="post" action="/members">@csrf<input type="hidden" name="github" value="{{ $p->github }}"><select aria-label="Роль {{ $p->login }}" name="role"><option value="developer">Разработчик</option><option value="lead" @selected($p->role==='lead')>Руководитель</option><option value="blocked">Закрыть доступ</option></select><button>Применить</button></form>
@endif</article>
@endforeach
</div>@endsection
