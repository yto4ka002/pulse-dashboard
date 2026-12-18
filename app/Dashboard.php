<?php

namespace App;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class Dashboard
{
    public function __construct(private ReviewClock $clock) {}

    public function data(Request $request): array
    {
        $demo = config('dashboard.demo');
        $projects = DB::table('projects')->where('demo', $demo)
            ->when(! $demo, fn ($q) => $q->whereIn('slug', config('dashboard.projects')))
            ->orderBy('slug')->get()->keyBy('id');
        $days = $request->integer('days', 14);
        $project = $request->integer('project');
        $tab = $request->query('tab', 'queue');
        abort_unless(in_array($days, [7, 14, 30], true) && (! $project || $projects->has($project)) && in_array($tab, ['queue', 'merged', 'errors'], true), 404);
        $scope = $project ? $projects->only([$project]) : $projects;
        $now = CarbonImmutable::now();
        $start = $now->startOfDay()->subDays($days - 1);
        $pulls = DB::table('pulls')->whereIn('project_id', $scope->keys())->orderBy('opened')->get();
        $queue = $pulls->where('waiting', 1);
        foreach ($pulls as $p) {
            $p->slug = $projects[$p->project_id]->slug;
            $p->url = "https://github.com/$p->slug/pull/$p->number";
            $p->alert = $this->clock->describe(CarbonImmutable::parse($p->opened), $now);
        }
        $late = $queue->filter(fn ($p) => $p->alert['late'])->count();
        $merged = $pulls->filter(fn ($p) => $p->merged && $p->merged >= $start->toDateTimeString())->sortByDesc('merged');
        $median = $pulls->filter(fn ($p) => $p->reviewed && $p->opened >= $start->toDateTimeString())->map(fn ($p) => CarbonImmutable::parse($p->opened)->diffInMinutes($p->reviewed))->median();
        $review = $median === null ? 'Нет данных' : intdiv((int) round($median), 60).' ч '.((int) round($median) % 60).' мин';
        $runs = DB::table('runs')->whereIn('project_id', $scope->keys())->where('finished', '>=', $start)->orderByDesc('finished')->get();
        $errors = $runs->where('result', 'failure');
        foreach ($errors as $r) {
            $r->slug = $projects[$r->project_id]->slug;
            $r->url = "https://github.com/$r->slug/actions/runs/$r->run/attempts/$r->attempt";
        }
        $total = $runs->count();
        $passed = $total - $errors->count();
        $rate = $total ? round(100 * $passed / $total, 1) : null;
        $series = [];
        for ($i = 0; $i < $days; $i++) {
            $date = $start->addDays($i);
            $series[$date->format('d.m')] = $merged->filter(fn ($p) => str_starts_with($p->merged, $date->toDateString()))->count();
        }
        $failed = $scope->contains('failed', 1);
        $updated = $scope->min('synced_at');
        $lead = (string) $request->session()->get('github_id') === (string) config('dashboard.lead') && ! $demo && config('dashboard.lead');

        return compact('demo', 'projects', 'project', 'days', 'start', 'tab', 'queue', 'late', 'merged', 'review', 'errors', 'total', 'passed', 'rate', 'series', 'failed', 'updated', 'lead');
    }
}
