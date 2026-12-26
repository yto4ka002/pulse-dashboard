<?php

namespace App;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

final class GitHubSync
{
    private function get(string $path, array $params = []): array
    {
        $request = Http::acceptJson()->timeout(15)->withoutRedirecting();
        if ($token = config('dashboard.token')) {
            $request->withToken($token);
        }

        return $request->get('https://api.github.com/repos/'.$path, $params)->throw()->json();
    }

    private function pages(string $path, array $params = [], ?string $key = null): \Generator
    {
        for ($page = 1; $page <= 10; $page++) {
            $data = $this->get($path, $params + ['per_page' => 100, 'page' => $page]);
            $items = $key ? $data[$key] : $data;
            yield from $items;
            if (count($items) < 100) {
                return;
            }
        }
        throw new RuntimeException('Pagination cap reached');
    }

    public function refresh(): bool
    {
        $ok = true;
        foreach (config('dashboard.projects') as $slug) {
            if (! preg_match('~^[\w.-]+/[\w.-]+$~D', $slug) || str_starts_with($slug, 'demo/') || in_array('..', explode('/', $slug), true)) {
                $ok = false;

                continue;
            }
            DB::table('projects')->insertOrIgnore(['slug' => $slug]);
            $id = DB::table('projects')->where('slug', $slug)->value('id');
            try {
                $done = Cache::lock('sync:'.$slug, 1800)->get(function () use ($slug, $id) {
                    $this->load($slug, $id);

                    return true;
                });
                if (! $done) {
                    $ok = false;
                }
            } catch (Throwable $error) {
                logger()->warning('GitHub sync failed', ['project' => $slug, 'type' => $error::class, 'code' => $error->getCode()]);
                DB::table('projects')->where('id', $id)->update(['failed' => true]);
                $ok = false;
            }
        }

        return $ok;
    }

    private function load(string $slug, int $id): void
    {
        $since = CarbonImmutable::now()->startOfDay()->subDays(59);
        $commits = [];
        foreach ($this->pages("$slug/commits", ['since' => $since->toIso8601String()]) as $entry) {
            $commits[$entry['sha']] = [
                'project_id' => $id, 'sha' => $entry['sha'],
                'author' => $entry['author']['login'] ?? 'Без аккаунта GitHub',
                'github_id' => $entry['author']['id'] ?? null,
                'subject' => strtok($entry['commit']['message'], "\r\n") ?: 'Без описания',
                'committed_at' => CarbonImmutable::parse($entry['commit']['committer']['date'])->utc(),
            ];
        }
        $pulls = [];
        $runs = [];
        foreach (['open', 'closed'] as $state) {
            foreach ($this->pages("$slug/pulls", ['state' => $state, 'sort' => 'updated', 'direction' => 'desc']) as $pr) {
                if ($state === 'closed' && CarbonImmutable::parse($pr['updated_at'])->lt($since)) {
                    break;
                }
                $number = (int) $pr['number'];
                $first = null;
                foreach ($this->pages("$slug/pulls/$number/reviews") as $review) {
                    if (empty($review['submitted_at']) || $review['state'] === 'PENDING' || $review['user']['id'] === $pr['user']['id']) {
                        continue;
                    }
                    $date = CarbonImmutable::parse($review['submitted_at'])->utc();
                    if (! $first || $date->lt($first)) {
                        $first = $date;
                    }
                }
                $pulls[$number] = ['project_id' => $id, 'number' => $number, 'title' => $pr['title'], 'author' => $pr['user']['login'], 'waiting' => $state === 'open' && ! $pr['draft'] && ! $first, 'opened' => CarbonImmutable::parse($pr['created_at'])->utc(), 'reviewed' => $first, 'merged' => $pr['merged_at'] ? CarbonImmutable::parse($pr['merged_at'])->utc() : null];
            }
        }
        foreach ($this->pages("$slug/actions/runs", [], 'workflow_runs') as $run) {
            $runId = (int) $run['id'];
            $latest = (int) $run['run_attempt'];
            for ($attempt = $latest; $attempt >= 1; $attempt--) {
                $item = $attempt === $latest ? $run : $this->get("$slug/actions/runs/$runId/attempts/$attempt");
                if (! in_array($item['conclusion'], ['success', 'failure'], true)) {
                    continue;
                }
                $finished = CarbonImmutable::parse($item['updated_at'])->utc();
                if ($finished->gte($since)) {
                    $runs[] = ['project_id' => $id, 'run' => $runId, 'attempt' => $attempt, 'workflow' => $item['name'] ?? 'CI', 'result' => $item['conclusion'], 'finished' => $finished];
                }
            }
        }
        DB::transaction(function () use ($id, $pulls, $runs, $commits) {
            foreach (['pulls' => $pulls, 'runs' => $runs, 'git_commits' => $commits] as $table => $rows) {
                DB::table($table)->where('project_id', $id)->delete();
                foreach (array_chunk(array_values($rows), 80) as $chunk) {
                    DB::table($table)->insert($chunk);
                }
            }
            DB::table('projects')->where('id', $id)->update(['synced_at' => now(), 'failed' => false]);
        });
    }
}
