<small>{{ $unit??'Слияния' }} за 56 дней · от ранних к новым</small>
<div class="heat">
@for($offset=55;$offset>=0;$offset--)
@php
$date=today()->subDays($offset)->toDateString();
$n=$activity->get($date,0);
@endphp
<span tabindex="0" data-tip="{{ $date }} · {{ $n }} {{ ($unit??'')==='Коммиты'?'комм.':'PR' }}" title="{{ $date }} · {{ $n }} {{ ($unit??'')==='Коммиты'?'комм.':'PR' }}" style="background:{{ ['var(--line)','#d1cbff','#aba1fa','#8072eb','#5144cc'][min(4,$n)] }}"></span>
@endfor
</div>
