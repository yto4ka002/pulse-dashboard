<?php

namespace Tests\Feature;

use App\GitHubSync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GitHubTest extends TestCase
{
    use RefreshDatabase;

    public function test_sync_ignores_self_review_and_keeps_snapshot_on_failure(): void
    {
        config(['dashboard.projects' => ['org/site'], 'dashboard.demo' => false]);
        $failed = false;
        $date = now()->toIso8601String();
        Http::fake(function ($request) use (&$failed, $date) {
            if ($failed) {
                return Http::response([], 503);
            }
            if (str_contains($request->url(), '/commits')) {
                return Http::response([['sha' => str_repeat('a', 40), 'author' => ['login' => 'dev', 'id' => 1], 'commit' => ['message' => "Real title\nbody", 'committer' => ['date' => $date]]]]);
            }
            if (str_contains($request->url(), 'reviews')) {
                return Http::response([['user' => ['id' => 1], 'state' => 'COMMENTED', 'submitted_at' => $date]]);
            }
            if (str_contains($request->url(), 'attempts')) {
                return Http::response(['name' => 'CI', 'conclusion' => 'failure', 'updated_at' => $date]);
            }
            if (str_contains($request->url(), 'actions')) {
                return Http::response(['workflow_runs' => [['id' => 45, 'run_attempt' => 2, 'name' => 'CI', 'conclusion' => 'success', 'updated_at' => $date]]]);
            }
            if (str_contains($request->url(), 'state=closed')) {
                return Http::response([]);
            }

            return Http::response([['number' => 5, 'user' => ['id' => 1, 'login' => 'dev'], 'title' => 'Fix', 'draft' => false, 'created_at' => $date, 'merged_at' => null]]);
        });
        $sync = new GitHubSync;
        $this->assertTrue($sync->refresh());
        $this->assertTrue($sync->refresh());
        $this->assertDatabaseCount('runs', 2);
        $this->assertDatabaseHas('pulls', ['waiting' => 1, 'number' => 5]);
        $failed = true;
        $this->assertFalse($sync->refresh());
        $this->assertDatabaseCount('pulls', 1);
        $this->assertDatabaseCount('git_commits', 1);
        $this->assertDatabaseHas('git_commits', ['subject' => 'Real title', 'author' => 'dev']);
        $this->assertDatabaseHas('projects', ['failed' => 1]);
    }

    public function test_oauth_checks_state_and_membership(): void
    {
        config(['dashboard.demo' => false, 'dashboard.members' => ['12'], 'dashboard.lead' => '99']);
        Http::fake(['https://github.com/*' => Http::response(['access_token' => 'mock']), 'api.github.com/*' => Http::response(['id' => 12])]);
        $this->get('/callback?code=x&state=no')->assertForbidden();
        $this->withSession(['state' => 'ok'])->get('/callback?code=x&state=ok')->assertRedirect('/')->assertSessionHas('github_id', '12');
        $this->post('/refresh')->assertForbidden();
        $this->post('/logout')->assertSessionMissing('github_id');
    }
}
