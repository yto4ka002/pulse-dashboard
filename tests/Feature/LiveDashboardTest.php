<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LiveDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['dashboard.demo' => false, 'dashboard.local_access' => true, 'dashboard.members' => ['123'], 'dashboard.projects' => ['org/pulse'], 'dashboard.gemini' => 'fake-secret']);
        $id = DB::table('projects')->insertGetId(['demo' => false, 'slug' => 'org/pulse', 'synced_at' => now()]);
        DB::table('git_commits')->insert(['project_id' => $id, 'subject' => 'private-subject', 'sha' => str_repeat('a', 40), 'github_id' => '123', 'author' => 'alice', 'committed_at' => now()]);
    }

    public function test_local_switch_does_not_override_auth_outside_local_php_server(): void
    {
        $this->get('/')->assertForbidden();
        $this->postJson('/summary')->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_live_dashboard_uses_commit_activity_without_fake_merges(): void
    {
        $this->withSession(['github_id' => '123'])->get('/')->assertOk()->assertSee('Коммиты · 1')->assertSee('private-subject')->assertSee('Слияния · 0')->assertDontSee('fake-secret')->assertDontSee('demo/');
        $this->get('/team')->assertOk()->assertSee('private-subject');
        $this->get('/export.pdf')->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_gemini_receives_only_aggregates_and_caches_identical_summary(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => 'Сводка']]]]]])]);
        $this->withSession(['github_id' => '123']);
        for ($i = 0; $i < 2; $i++) {
            $this->postJson('/summary')->assertOk()->assertJson(['summary' => 'Сводка']);
        }
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request->hasHeader('x-goog-api-key', 'fake-secret') && ! str_contains($request->url(), 'fake-secret') && ! str_contains($request->body(), 'private-subject') && ! str_contains($request->body(), 'alice') && str_contains($request['contents'][0]['parts'][0]['text'], '"commits":1'));
    }

    public function test_quota_error_does_not_expose_provider_response(): void
    {
        Http::fake(['*' => Http::response(['error' => 'fake-secret'], 429)]);
        $this->withSession(['github_id' => '123'])->postJson('/summary')->assertStatus(503)->assertDontSee('fake-secret');
    }
}
