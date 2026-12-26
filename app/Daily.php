<?php

namespace App;

use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class Daily
{
    public static function capture(CarbonInterface $date): void
    {
        $day = $date->toDateString();
        $ids = Bulletin::projects()->keys();
        $interval = [$day.' 00:00:00', $day.' 23:59:59'];
        $merged = DB::table('pulls')->whereIn('project_id', $ids)->whereBetween('merged', $interval)->count();
        $runs = DB::table('runs')->whereIn('project_id', $ids)->whereBetween('finished', $interval)->pluck('result');
        $done = Workspace::table('tickets')->whereBetween('completed', $interval)->pluck('title');
        $events = Workspace::table('agenda')->where('day', $day)->pluck('title');
        $lines = ['Коммиты · '.DB::table('git_commits')->whereIn('project_id', $ids)->whereBetween('committed_at', $interval)->count(), "Слияния PR · $merged", 'Успешные CI · '.$runs->filter(fn ($v) => $v === 'success')->count().' из '.$runs->count(), 'Завершено задач · '.$done->count()];
        foreach ($done as $name) {
            $lines[] = '✓ '.$name;
        }
        foreach ($events as $name) {
            $lines[] = 'Календарь · '.$name;
        }
        Workspace::table('digests')->updateOrInsert(['demo' => config('dashboard.demo'), 'day' => $day], ['body' => implode("\n", $lines)]);
    }

    public static function history(): Collection
    {
        self::capture(today());

        return Workspace::table('digests')->orderByDesc('day')->limit(31)->get();
    }
}
