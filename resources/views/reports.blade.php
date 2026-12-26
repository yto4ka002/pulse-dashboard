@extends('layout')
@section('main')
<div class="heading row"><div><h1>Ежедневные отчёты</h1><p>Сегодняшняя сводка обновляется при открытии. Итоги дня сохраняются в 00:05 UTC.</p></div><a class="btn primary" href="/export.pdf">Обзор за 14 дней · PDF</a></div>
<div class="profiles">@foreach($reports as $report)
<article class="card"><h2>{{ $report->day }}</h2><p style="white-space:pre-line">{{ $report->body }}</p></article>
@endforeach</div>
@endsection
