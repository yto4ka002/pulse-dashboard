<?php

namespace App\Http\Controllers;

use App\Dashboard;
use App\GitHubSync;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class TeamController extends Controller
{
    public static function allowed(Request $request): bool
    {
        if (config('dashboard.demo')) {
            return app()->environment(['local', 'testing']);
        }

        return in_array((string) $request->session()->get('github_id'), config('dashboard.members'), true);
    }

    public function index(Request $request, Dashboard $dashboard)
    {
        if (! self::allowed($request)) {
            return response()->view('login', [], 403);
        }

        return view('dashboard', $dashboard->data($request));
    }

    public function login(Request $request)
    {
        abort_unless(config('dashboard.client') && config('dashboard.secret'), 503);
        $request->session()->put('state', $state = Str::random(48));

        return redirect()->away('https://github.com/login/oauth/authorize?'.http_build_query(['client_id' => config('dashboard.client'), 'state' => $state, 'redirect_uri' => config('app.url').'/callback']));
    }

    public function callback(Request $request)
    {
        $state = $request->session()->pull('state');
        abort_unless($state && hash_equals($state, (string) $request->string('state')) && $request->filled('code'), 403);
        $token = Http::acceptJson()->withoutRedirecting()->post('https://github.com/login/oauth/access_token', [
            'client_id' => config('dashboard.client'), 'client_secret' => config('dashboard.secret'), 'code' => $request->string('code')->toString(), 'redirect_uri' => config('app.url').'/callback',
        ])->json('access_token');
        abort_unless($token, 403);
        $id = (string) Http::withToken($token)->withoutRedirecting()->get('https://api.github.com/user')->json('id');
        abort_unless($id && in_array($id, config('dashboard.members'), true), 403);
        $request->session()->regenerate();
        $request->session()->put('github_id', $id);

        return redirect('/');
    }

    public function refresh(Request $request, GitHubSync $sync)
    {
        abort_unless(self::allowed($request) && ! config('dashboard.demo') && config('dashboard.lead') && (string) $request->session()->get('github_id') === (string) config('dashboard.lead'), 403);

        return back()->with('notice', $sync->refresh() ? 'Данные обновлены' : 'Не все проекты удалось обновить');
    }

    public function logout(Request $request)
    {
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
