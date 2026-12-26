@php
$max=max(4,ceil(max($series)/4)*4);
$points=[];
foreach(array_values($series) as $i=>$count) {
    $points[]=[round(34+640*$i/($days-1),2),206-180*$count/$max];
}
$line=implode(' ',array_map(fn($p)=>implode(',',$p),$points));
@endphp
<svg class="chart" viewBox="0 0 710 244" role="img" aria-label="{{ $demo?'Слияния':'Коммиты' }} по дням">
<defs><linearGradient id="fade" x2="0" y2="1"><stop stop-color="#7567fb" stop-opacity=".28"/><stop offset="1" stop-color="#7567fb" stop-opacity=".02"/></linearGradient></defs>
@for($i=0;$i<=4;$i++)
<path stroke="#e4e6f0" stroke-dasharray="4 4" d="M34 {{ 206-45*$i }}h640"/>
<text x="20" y="{{ 211-45*$i }}" text-anchor="end" fill="#68768e" font-size="13">{{ $max*$i/4 }}</text>
@endfor
<polygon points="34,206 {{ $line }} 674,206" fill="url(#fade)"/>
<polyline points="{{ $line }}" fill="none" stroke="#6156df" stroke-width="3" stroke-linejoin="round"/>
@foreach($series as $date=>$count)
@php([$x,$y]=$points[$loop->index])
<circle tabindex="0" data-tip="{{ $date }} · {{ $count }} {{ $demo?'PR':'комм.' }}" cx="{{ $x }}" cy="{{ $y }}" r="4" stroke="#6156df" stroke-width="2.5" fill="white"><title>{{ $date }} · {{ $count }} {{ $demo?'PR':'комм.' }}</title></circle>
@if($loop->index % ceil($days/7)===0)
<text x="{{ $x }}" y="233" text-anchor="middle" fill="#68768e" font-size="13">{{ $date }}</text>
@endif
@endforeach
</svg>
