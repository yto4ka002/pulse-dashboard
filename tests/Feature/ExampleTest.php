<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_csv_matches_selected_period_and_project(): void
    {
        config(['dashboard.demo' => true]);
        $this->freezeTime();
        $this->seed();
        $this->get('/')->assertOk()->assertSee('90%')->assertSee('Очередь ревью');
        $this->get('/?days=7&tab=merged')->assertOk()->assertSee('Слияния · 35');
        $this->get('/?days=30&tab=errors')->assertOk()->assertSee('Ошибки CI · 11');
        $export = $this->get('/export?days=14')->assertOk()->streamedContent();
        $this->assertStringContainsString('Все;14;6;2;', $export);
        $this->assertStringContainsString(';80;72;8;90', $export);
        $id = DB::table('projects')->where('slug', 'demo/dashboard')->value('id');
        $this->assertStringContainsString('demo/dashboard;7;2;1;', $this->get("/export?days=7&project=$id")->streamedContent());
        $this->get('/export?days=99')->assertNotFound();
    }

    public function test_csv_keeps_the_year_when_the_period_crosses_january(): void
    {
        config(['dashboard.demo' => true]);
        $this->travelTo(now()->setDate(2026, 1, 3)->startOfDay());
        $csv = $this->get('/export?days=7')->assertOk()->streamedContent();
        $this->assertStringContainsString("2025-12-31;0\n2026-01-01;0", $csv);
        $this->assertStringEndsWith("2026-01-03;0\n", $csv);
    }

    public function test_private_mode_excludes_demo_data_and_denies_anonymous_export(): void
    {
        $this->seed();
        config(['dashboard.demo' => false, 'dashboard.members' => ['12']]);
        $this->get('/')->assertForbidden();
        $this->get('/export')->assertForbidden();
        $this->withSession(['github_id' => '12'])->get('/')->assertOk()->assertSee('Нет данных')->assertDontSee('demo/dashboard');
    }
}
