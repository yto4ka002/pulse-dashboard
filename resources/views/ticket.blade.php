<dialog id="{{ $t?'edit'.$t->id:'new' }}">
<form class="stack" method="post" action="/work/tickets{{ $t?'/'.$t->id:'' }}">
@csrf
<div class="row"><h2>{{ $t?'Задача #'.$t->id:'Новая задача' }}</h2><button type="button" data-close>×</button></div>
<label>Название<input name="title" required maxlength="110" value="{{ $t?->title }}"></label>
<label>Описание<textarea name="details" maxlength="1500">{{ $t?->details }}</textarea></label>
<div class="pair">
<label>Статус<select name="stage">@foreach(App\Workspace::STAGES as $v=>$label)<option value="{{ $v }}" @selected($v===$t?->stage)>{{ $label }}</option>@endforeach</select></label>
<label>Приоритет<select name="priority">@foreach(App\Workspace::PRIORITIES as $v=>$label)<option value="{{ $v }}" @selected($v===($t?->priority??'normal'))>{{ $label }}</option>@endforeach</select></label>
<label>Исполнитель<select name="owner"><option value="">Не назначен</option>@foreach($people->where('state','active') as $p)<option value="{{ $p->github }}" @selected($p->github===$t?->owner)>{{ $p->login }}</option>@endforeach</select></label>
<label>Срок<input type="date" name="due" value="{{ $t?->due }}"></label></div>
<label>Спринт<select name="cycle_id"><option value="">Вне спринта</option>@foreach($cycles as $s)<option value="{{ $s->id }}" @selected($s->id===($t?$t->cycle_id:$selected))>{{ $s->title }}</option>@endforeach</select></label>
<button class="primary">Сохранить</button></form>
@if($t)@include('remove',['path'=>'tickets/'.$t->id])@endif
</dialog>
