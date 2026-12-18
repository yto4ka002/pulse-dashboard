<?php

use App\GitHubSync;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('dashboard:sync', function (GitHubSync $sync) {
    if (config('dashboard.demo') || ! config('dashboard.projects')) {
        $this->warn('Set DASHBOARD_DEMO=false and GITHUB_PROJECTS first.');

        return 1;
    }

    return $sync->refresh() ? 0 : 1;
})->purpose('Refresh team projects from GitHub');

Schedule::command('dashboard:sync')->everyFifteenMinutes()->withoutOverlapping()->when(fn () => ! config('dashboard.demo'));
