<?php

namespace Tests\Feature;

use App\Bulletin;
use App\Daily;
use App\Telegram;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WorkspaceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['dashboard.demo' => true]);
        $this->seed();
    }

    public function test_workspace_views_and_search(): void
    {
        $this->withoutExceptionHandling();
        foreach (['/', '/board', '/sprints', '/calendar', '/team', '/notifications', '/history', '/reports'] as $path) {
            $this->get($path)->assertOk()->assertSee('Pulse');
        }
        $this->get('/search?q='.urlencode('КАРТОЧКИ'))->assertJsonFragment(['text' => 'Задача #3 · Сверстать карточки профиля']);
        $this->get('/')->assertViewHas('score', 84);
    }

    public function test_sprint_ticket_and_agenda_lifecycle(): void
    {
        $this->post('/work/cycles', ['title' => 'Май', 'starts' => '2026-05-01', 'ends' => '2026-04-30'])->assertSessionHasErrors('ends');
        $this->post('/work/cycles', ['title' => 'Май', 'starts' => '2026-05-01', 'ends' => '2026-05-10'])->assertSessionHasNoErrors();
        $cycle = DB::table('cycles')->max('id');
        $data = ['title' => 'Проверить авторизацию', 'stage' => 'todo', 'priority' => 'normal', 'cycle_id' => $cycle];
        $this->post('/work/tickets', $data)->assertSessionHasNoErrors();
        $id = DB::table('tickets')->max('id');
        $data['stage'] = 'done';
        $this->post('/work/tickets/'.$id, $data)->assertSessionHasNoErrors();
        $this->get('/reports')->assertSee($data['title']);
        $this->delete('/work/cycles/'.$cycle)->assertRedirect();
        $this->assertDatabaseHas('tickets', ['id' => $id, 'cycle_id' => null, 'stage' => 'done']);
        $this->delete('/work/tickets/'.$id)->assertRedirect();
        $this->assertDatabaseMissing('tickets', ['id' => $id]);
        $this->post('/work/agenda', ['title' => 'Релиз Beta', 'day' => today()->toDateString(), 'time' => '10:00', 'kind' => 'release'])->assertSessionHasNoErrors();
        $this->get('/calendar')->assertSee('Релиз Beta');
        $this->get('/history')->assertSee('Проверить авторизацию');
    }

    public function test_private_mode_permissions_and_separation(): void
    {
        config(['dashboard.demo' => false, 'dashboard.members' => ['1', '2'], 'dashboard.lead' => '1']);
        foreach (['/team', '/search?q=foo', '/board', '/export.pdf', '/notifications', '/history'] as $path) {
            $this->get($path)->assertForbidden();
        }
        $this->withSession(['github_id' => '2'])->get('/board')->assertOk()->assertDontSee('Проверить выгрузку');
        $this->delete('/work/tickets/1')->assertNotFound();
        $this->post('/members', ['github' => '3', 'role' => 'lead'])->assertForbidden();
        $this->post('/work/cycles')->assertForbidden();
        $this->withSession(['github_id' => '1'])->post('/members', ['github' => '3', 'role' => 'developer'])->assertRedirect();
        $this->assertDatabaseHas('people', ['github' => '3', 'state' => 'invited']);
        $this->post('/members', ['github' => '2', 'role' => 'blocked'])->assertRedirect();
        $this->withSession(['github_id' => '2'])->get('/board')->assertForbidden();
    }

    public function test_reports_pdf_and_read_state(): void
    {
        Daily::capture(today());
        Daily::capture(today());
        $this->assertDatabaseCount('digests', 1);
        $pdf = $this->get('/export.pdf?days=30')->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
        $this->post('/read')->assertRedirect();
        $this->assertCount(0, Bulletin::items('249853300')->where('seen', false));
        $this->assertNotEmpty(Bulletin::items('370141547')->where('seen', false));
    }

    public function test_telegram_does_not_send_demo_or_duplicate_alerts_and_retries_failure(): void
    {
        Http::fake(['*' => Http::sequence()->pushStatus(503)->push(['ok' => true])]);
        config(['dashboard.bot' => 'test', 'dashboard.chat' => '123']);
        $bot = new Telegram;
        $this->assertFalse($bot->deliver());
        Http::assertNothingSent();
        config(['dashboard.demo' => false]);
        DB::table('tickets')->where('id', 1)->update(['demo' => false]);
        $this->assertFalse($bot->deliver());
        $this->assertTrue($bot->deliver());
        $this->assertTrue($bot->deliver());
        Http::assertSentCount(2);
    }
}
