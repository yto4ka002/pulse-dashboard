<?php

namespace App\Http\Controllers;

use App\Workspace;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class RepositoryController extends Controller
{
    public function __invoke(Request $request)
    {
        abort_unless(TeamController::allowed($request) && !config('dashboard.demo') && !Workspace::localAccess(), 403);

        $page = max(1, $request->integer('page', 1));
        $projects = $commits = $issues = [];
        $next = false;
        $repo = $error = null;
        $login = !$request->session()->has('github_access');

        if (!$login) {
            $api = Http::withToken(decrypt(session('github_access')))->acceptJson()
                ->withoutRedirecting()->connectTimeout(3)->timeout(8);
            try {
                $list = $api->get('https://api.github.com/user/repos', [
                    'sort' => 'pushed', 'direction' => 'desc', 'per_page' => 100, 'page' => $page,
                ]);
                if ($list->unauthorized()) {
                    $request->session()->forget('github_access');
                    $login = true;
                } elseif (!$list->successful()) {
                    $error = 'GitHub не вернул список репозиториев. Повторите попытку позже.';
                } else {
                    $projects = $list->json();
                    $next = str_contains($list->header('Link') ?? '', 'rel="next"');
                    // Only use paths returned by GitHub for this account.
                    if ($request->filled('repo')) {
                        $repo = collect($projects)->firstWhere('id', $request->integer('repo'));
                        if (!$repo) {
                            $error = 'Репозиторий не найден на этой странице. Выберите его из списка.';
                        } else {
                            $url = 'https://api.github.com/repos/'.$repo['full_name'];
                            $history = $api->get($url.'/commits', ['per_page' => 10]);
                            $open = $api->get($url.'/issues', ['per_page' => 10, 'state' => 'open', 'sort' => 'updated']);
                            $commits = $history->successful() ? $history->json() : [];
                            $issues = $open->successful() ? $open->json() : [];
                            if ((!$history->successful() && $history->status() !== 409) || !$open->successful()) {
                                $error = 'GitHub вернул не все данные по репозиторию.';
                            }
                        }
                    }
                }
            } catch (ConnectionException) {
                $error = 'Нет связи с GitHub. Повторите попытку позже.';
            }
        }

        return response()->view('repositories', compact('projects', 'page', 'next', 'repo', 'commits', 'issues', 'login', 'error'))
            ->header('Cache-Control', 'private, no-store');
    }
}
