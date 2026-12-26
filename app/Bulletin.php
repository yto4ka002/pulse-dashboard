<?php

namespace App;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class Bulletin
{
    public static function projects(): Collection
    {
        return DB::table('projects')->where('demo', config('dashboard.demo'))->when(! config('dashboard.demo'), fn ($q) => $q->whereIn('slug', config('dashboard.projects')))->pluck('slug', 'id');
    }

    public static function items(string $recipient): Collection
    {
        $items = collect();
        $read = Workspace::table('receipts')->where('recipient', $recipient)->pluck('fingerprint')->flip();
        $add = function (string $key, string $label, string $text, string $link) use ($items, $read) {
            $fingerprint = hash('sha256', $key);
            $seen = $read->has($fingerprint);
            $items->push(compact('fingerprint', 'label', 'text', 'link', 'seen'));
        };
        foreach (Workspace::table('tickets')->where('stage', '!=', 'done')->where('due', '<=', today()->addDay()->toDateString())->orderBy('due')->get() as $t) {
            $late = $t->due < today()->toDateString();
            $add("due:$t->id:$t->due:".(int) $late, $late ? 'Просрочено' : 'Срок близко', "$t->title · $t->due", '/board#ticket-'.$t->id);
        }
        $projects = self::projects();
        foreach (DB::table('runs')->whereIn('project_id', $projects->keys())->where('result', 'failure')->where('finished', '>=', now()->subDay())->get() as $r) {
            $add("ci:$r->project_id:$r->run:$r->attempt", 'Ошибка CI', $projects[$r->project_id].' · '.$r->workflow.' #'.$r->run, '/?tab=errors#activity');
        }
        foreach (DB::table('pulls')->whereIn('project_id', $projects->keys())->where('waiting', 1)->get() as $p) {
            $late = $p->opened <= now()->subDay()->toDateTimeString();
            $add("pr:$p->project_id:$p->number:".(int) $late, $late ? 'Ревью от суток' : 'Новый PR', $projects[$p->project_id].' #'.$p->number.' · '.$p->title, '/?tab=queue#activity');
        }

        return $items->sortBy('seen')->values();
    }

    public static function mark(string $recipient, Collection $items): void
    {
        foreach ($items as $item) {
            Workspace::table('receipts')->insertOrIgnore(['recipient' => $recipient, 'demo' => config('dashboard.demo'), 'fingerprint' => $item['fingerprint']]);
        }
    }
}
