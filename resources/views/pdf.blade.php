<!doctype html><html lang="ru"><meta charset="utf-8">
<style>
body{font:11pt "DejaVu Sans";color:#172038;margin:18px}h1{font-size:23pt;color:#5447c5}h2{font-size:14pt;margin:24px 0 7px}table{width:100%;border-collapse:collapse}td{padding:8px;background:#eff1fc;border:2px solid white}small{color:#606887;font-size:9pt}.bars td{vertical-align:bottom;padding:1px;text-align:center;background:white;border:0;font-size:7pt}.bar{background:#6156df;margin:0 1px}.note{border-left:4px solid #6156df;padding-left:12px}
</style><body>
<h1>Pulse · Обзор разработки</h1>
<p>{{ $project ? $projects[$project]->slug : 'Все репозитории' }} · {{ $start->format('d.m.Y') }} — {{ today()->format('d.m.Y') }} UTC {{ $demo?'· Демо':'' }}</p>
@if($failed)<p>Часть данных не обновилась</p>@endif
<table><tr><td>Слито PR</td><td>{{ $merged->count() }}</td><td>Предыдущий период</td><td>{{ $previous }}</td></tr>
<tr><td>Успех CI</td><td>{{ $rate===null?'—':$rate.'%' }}</td><td>Предыдущий период</td><td>{{ $oldRate===null?'—':$oldRate.'%' }}</td></tr>
<tr><td>Ждут ревью</td><td>{{ $queue->count() }}</td><td>Медиана ожидания</td><td>{{ $review }}</td></tr></table>
<h2>{{ $demo?'Слияния по дням':'Коммиты за период · '.$commits->count() }}</h2>
@php($series=$demo?$series:$commitSeries)
<table class="bars"><tr>@foreach($series as $date=>$v)<td width="{{ 100/$days }}%">{{ $v }}<div class="bar" style="height:{{ max(1,100*$v/max(1,max($series))) }}px"></div>{{ $loop->index%ceil($days/7)===0?substr($date,0,2):'' }}</td>@endforeach</tr></table>
<h2>Индекс здоровья · {{ $score??'нет данных CI' }} {{ $score!==null?'/ 100':'' }}</h2>
@foreach($costs as $label=>$cost)<div>{{ $label }} · −{{ $cost }}</div>@endforeach
<h2>Сегодня во всей команде · {{ $daily->day }}</h2>
<div class="note">{!! nl2br(e($daily->body)) !!}</div>
</body></html>
