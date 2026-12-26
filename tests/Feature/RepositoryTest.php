<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RepositoryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['dashboard.demo' => false, 'dashboard.members' => ['12', '13']]);
        Http::preventStrayRequests();
    }

    public function test_repositories_use_the_signed_in_account_and_do_not_change_team_projects(): void
    {
        $repo = ['id' => 17, 'full_name' => 'dev/site', 'private' => false, 'archived' => false,
            'description' => 'Website', 'default_branch' => 'main', 'pushed_at' => null,
            'language' => 'PHP', 'stargazers_count' => 1, 'forks_count' => 0, 'open_issues_count' => 1];
        Http::fake([
            'github.com/login/*' => Http::response(['access_token' => 'personal-token']),
            'api.github.com/user' => Http::response(['id' => 12, 'login' => 'dev']),
            'api.github.com/user/repos*' => fn ($request) => $request->hasHeader('Authorization', 'Bearer personal-token')
                ? Http::response([$repo], 200, ['Link' => '<url>; rel="next"']) : Http::response([]),
            'api.github.com/repos/dev/site/commits*' => Http::response([['sha' => 'abcdef1',
                'commit' => ['author' => ['name' => 'Dev', 'date' => '2026-12-01'], 'message' => 'Add homepage']]]),
            'api.github.com/repos/dev/site/issues*' => Http::response([['number' => 8, 'title' => 'Fix layout', 'pull_request' => []]]),
        ]);
        $this->get('/repositories')->assertForbidden();
        $this->withSession(['github_id' => '12'])->get('/repositories')->assertSee('Войти через GitHub');
        $this->withSession(['state' => 'ok'])->get('/callback?code=x&state=ok')->assertRedirect('/');
        $this->get('/repositories')->assertOk()->assertSee('dev/site')->assertSee('Далее')->assertDontSee('personal-token');
        $this->get('/repositories?repo=17')->assertOk()->assertSee('Add homepage')->assertSee('Fix layout')->assertSee('/pull/8');
        $this->post('/logout')->assertSessionMissing('github_access');
        $this->withSession(['github_id' => '13', 'github_access' => encrypt('other')])
            ->get('/repositories?repo=17')->assertDontSee('dev/site')->assertSee('не найден');
        $this->assertDatabaseMissing('projects', ['slug' => 'dev/site']);
    }

    public function test_expired_access_requires_new_login(): void
    {
        Http::fake(['api.github.com/user/repos*' => Http::response([], 401)]);
        $this->withSession(['github_id' => '12', 'github_access' => encrypt('expired')])
            ->get('/repositories')->assertOk()->assertSee('Войти через GitHub')->assertSessionMissing('github_access');
    }
}
