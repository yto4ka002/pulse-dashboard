<?php

use App\Dashboard;
use App\GeminiSummary;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\RepositoryController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\WorkController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::controller(TeamController::class)->group(function () {
    Route::get('/', 'index');
    Route::get('/login', 'login')->middleware('throttle:10,1');
    Route::get('/callback', 'callback')->middleware('throttle:10,1');
    Route::post('/refresh', 'refresh')->middleware('throttle:2,1,refresh');
    Route::post('/logout', 'logout');
});
Route::get('/export', ExportController::class);
Route::get('/repositories', RepositoryController::class)->middleware('throttle:60,1,repos');

Route::controller(WorkController::class)->group(function () {
    Route::get('/{page}', 'page')->whereIn('page', ['board', 'sprints', 'team', 'calendar', 'notifications', 'reports', 'history']);
    Route::match(['post', 'delete'], '/work/{kind}/{id?}', 'save')->whereIn('kind', ['tickets', 'cycles', 'agenda'])->where('id', '[1-9][0-9]*');
    Route::post('/members', 'member');
    Route::post('/read', 'read');
});

Route::get('/export.pdf', [ReportController::class, 'pdf'])->middleware('throttle:10,1,pdf');
Route::get('/search', [ReportController::class, 'search'])->middleware('throttle:120,1,search');

Route::post('/summary', function (Request $request, Dashboard $dashboard, GeminiSummary $ai) {
    abort_unless(TeamController::allowed($request) && ! config('dashboard.demo'), 403);
    $data = $dashboard->data($request);
    try {
        return response()->json(['summary' => $ai->generate($data)]);
    } catch (DomainException $error) {
        return response()->json(['error' => $error->getMessage()], 503);
    }
})->middleware('throttle:5,1,summary');

Route::get('/health', function () {
    if (config('dashboard.container') && ! (config('dashboard.client') && config('dashboard.secret'))) {
        abort_unless(TeamController::allowed(request()), 503);
    }
    Illuminate\Support\Facades\DB::table('git_commits')->exists();

    return response()->json(['status' => 'ok']);
});
