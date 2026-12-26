<?php

use App\Daily;
use App\GitHubSync;
use App\Telegram;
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

Artisan::command('pulse:daily', function () {
    Daily::capture(today()->subDay());
})->dailyAt('00:05');
Artisan::command('pulse:notify', function () {
    return (new Telegram)->deliver() ? 0 : 1;
})->everyFifteenMinutes()->withoutOverlapping()->when(fn () => ! config('dashboard.demo') && config('dashboard.bot') && config('dashboard.chat'));
