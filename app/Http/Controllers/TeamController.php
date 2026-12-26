<?php

namespace App\Http\Controllers;

use App\Dashboard;
use App\GitHubSync;
use App\Workspace;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class TeamController extends Controller
{
    public static function allowed(Request $request): bool
    {
        if (config('dashboard.demo')) {
            return app()->environment(['local', 'testing']);
        }

        return Workspace::localAccess() || Workspace::members()->get((string) $request->session()->get('github_id'))?->state === 'active';
    }

    public function index(Request $request, Dashboard $dashboard)
    {
        if (! self::allowed($request)) {
            return response()->view('login', [], 403);
        }

        if (! app()->runningUnitTests() && ! config('dashboard.demo') && Cache::add('pulse-sync-on-open', true, 900)) {
            $fresh = DB::table('projects')->where('demo', false)->whereIn('slug', config('dashboard.projects'))->where('synced_at', '>=', now()->subMinutes(15))->count();
            if ($fresh < count(config('dashboard.projects'))) {
                app(GitHubSync::class)->refresh();
            }
        }

        return view('dashboard', $dashboard->data($request));
    }

    public function login(Request $request)
    {
        abort_unless(config('dashboard.client') && config('dashboard.secret'), 503);
        $request->session()->put('state', $state = Str::random(48));

        return redirect()->away('https://github.com/login/oauth/authorize?'.http_build_query([
            'client_id' => config('dashboard.client'),
            'state' => $state,
            'redirect_uri' => config('app.url').'/callback',
            'prompt' => 'select_account',
        ]));
    }

    public function callback(Request $request)
    {
        $state = $request->session()->pull('state');
        abort_unless($state && hash_equals($state, (string) $request->string('state')) && $request->filled('code'), 403);
        $token = Http::acceptJson()->withoutRedirecting()->post('https://github.com/login/oauth/access_token', [
            'client_id' => config('dashboard.client'), 'client_secret' => config('dashboard.secret'), 'code' => $request->string('code')->toString(), 'redirect_uri' => config('app.url').'/callback',
        ])->json('access_token');
        abort_unless($token, 403);
        $user = Http::withToken($token)->withoutRedirecting()->get('https://api.github.com/user')->json();
        $id = (string) ($user['id'] ?? '');
        abort_unless(Workspace::signIn($id, $user['login'] ?? null), 403);
        $request->session()->regenerate();
        $request->session()->put('github_id', $id);
        $request->session()->put('github_access', encrypt($token));

        return redirect('/');
    }

    public function refresh(Request $request, GitHubSync $sync)
    {
        abort_unless(self::allowed($request) && ! config('dashboard.demo') && Workspace::manager(), 403);

        return back()->with('notice', $sync->refresh() ? 'Данные обновлены' : 'Не все проекты удалось обновить');
    }

    public function logout(Request $request)
    {
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
