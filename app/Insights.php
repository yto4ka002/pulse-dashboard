<?php

namespace App;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class Insights
{
    public static function summary(Collection $scope, CarbonImmutable $start, int $days, int $count, ?float $rate, int $late, bool $failed): array
    {
        $before = $start->subDays($days);
        $old = fn (string $table, string $field) => DB::table($table)->whereIn('project_id', $scope->keys())->where($field, '>=', $before)->where($field, '<', $start);
        $previous = $old('pulls', 'merged')->count();
        $history = $old('runs', 'finished')->pluck('result');
        $oldRate = $history->isEmpty() ? null : round(100 * $history->filter(fn ($v) => $v === 'success')->count() / $history->count(), 1);
        $delta = $count - $previous;
        $change = $rate !== null && $oldRate !== null ? round($rate - $oldRate, 1) : null;
        $costs = ['Ошибки CI' => $rate === null ? 0 : round((100 - $rate) * 0.6), 'Ревью от суток' => min(30, 5 * $late), 'Сбой загрузки' => $failed ? 10 : 0];
        $score = $rate === null ? null : 100 - array_sum($costs);
        $activity = DB::table('pulls')->whereIn('project_id', $scope->keys())->where('merged', '>=', today()->subDays(55))->get()->countBy(fn ($p) => substr($p->merged, 0, 10));

        return compact('score', 'costs', 'activity', 'before', 'delta', 'previous', 'oldRate', 'change');
    }
}
