<?php

namespace App\Http\Controllers;

use App\Bulletin;
use App\Daily;
use App\Dashboard;
use App\Workspace as W;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class WorkController extends Controller
{
    public function page(Request $r, string $page, Dashboard $dashboard): View
    {
        abort_unless(TeamController::allowed($r), 403);
        $people = W::members()->reject(fn ($p) => $p->state === 'blocked');
        $manager = W::manager();
        $tickets = W::table('tickets')->orderByDesc('id')->get();
        $cycles = W::table('cycles')->orderByDesc('starts')->get();
        $events = W::table('agenda')->orderBy('day')->orderBy('time')->get();
        $journal = W::table('journal')->latest()->limit(200)->get();
        $month = $r->query('month', now()->format('Y-m'));
        abort_unless(is_string($month) && preg_match('/^20\d\d-(0[1-9]|1[0-2])$/D', $month), 404);
        $first = CarbonImmutable::parse($month.'-01');
        $extra = [];
        if ($page === 'notifications') {
            $extra['alerts'] = Bulletin::items(W::actor());
        }
        if ($page === 'reports') {
            $extra['reports'] = Daily::history();
        }
        if ($page === 'team') {
            $extra['history'] = DB::table('git_commits')->whereIn('project_id', Bulletin::projects()->keys())->orderByDesc('committed_at')->get();
            $extra['pulls'] = DB::table('pulls')->whereIn('project_id', $dashboard->data($r)['projects']->keys())->orderByDesc('opened')->get();
        }

        return view($page, compact('people', 'manager', 'tickets', 'cycles', 'events', 'journal', 'first') + $extra);
    }

    public function save(Request $r, string $kind, ?int $id = null): RedirectResponse
    {
        abort_unless(TeamController::allowed($r), 403);
        if ($kind !== 'tickets') {
            abort_unless(W::manager(), 403);
        }
        $table = W::table($kind);
        $old = $id ? $table->where('id', $id)->first() : null;
        abort_if($id && ! $old, 404);
        $title = ['title' => 'required|string|max:110'];
        $rules = match ($kind) {
            'tickets' => $title + ['stage' => ['required', Rule::in(array_keys(W::STAGES))], 'priority' => ['required', Rule::in(array_keys(W::PRIORITIES))], 'details' => 'nullable|string|max:1500', 'owner' => ['nullable', Rule::in(W::members()->where('state', 'active')->keys()->all())], 'cycle_id' => ['nullable', 'integer', Rule::in(W::table('cycles')->pluck('id')->all())], 'due' => 'nullable|date_format:Y-m-d'],
            'cycles' => $title + ['starts' => 'required|date_format:Y-m-d', 'ends' => 'required|date_format:Y-m-d|after_or_equal:starts'],
            'agenda' => $title + ['kind' => 'required|in:release,meeting', 'day' => 'required|date_format:Y-m-d', 'time' => 'required|date_format:H:i'],
        };
        $label = ['tickets' => 'Задача', 'cycles' => 'Спринт', 'agenda' => 'Событие'][$kind];
        $delete = $r->isMethod('delete');
        abort_if($delete && ! $old, 404);
        $data = $delete ? [] : $r->validate($rules);
        DB::transaction(function () use ($data, $kind, $id, $table, $old, $label, $delete) {
            if ($delete) {
                $table->delete();
                W::audit("Удаление · $label «{$old->title}»");

                return;
            }
            if ($kind === 'tickets') {
                $data['completed'] = $data['stage'] === 'done' ? ($old?->completed ?? now()) : null;
                $data['updated_at'] = now();
                if (! $id) {
                    $data['created_at'] = now();
                }
            }
            if ($old) {
                $table->update($data);
            } else {
                $table->insert($data + ['demo' => config('dashboard.demo')]);
            }
            $change = $old ? 'Изменение' : 'Создание';
            $step = $kind === 'tickets' ? ' · '.W::STAGES[$data['stage']] : '';
            W::audit("$change · $label «{$data['title']}»$step");
        });

        return back()->with('notice', $delete ? 'Запись удалена' : 'Сохранено');
    }

    public function member(Request $r): RedirectResponse
    {
        abort_unless(TeamController::allowed($r) && W::manager(), 403);
        $data = $r->validate(['github' => ['required', 'regex:/^[1-9][0-9]{0,14}$/D'], 'role' => 'required|in:lead,developer,blocked']);
        $id = (string) $data['github'];
        abort_if(in_array($id, [W::actor(), W::adminId()], true), 403);
        $person = W::members()->get($id);
        $state = $data['role'] === 'blocked' ? 'blocked' : ($person?->state === 'active' || config('dashboard.demo') ? 'active' : 'invited');
        DB::transaction(function () use ($id, $person, $data, $state) {
            W::table('people')->updateOrInsert(['demo' => config('dashboard.demo'), 'github' => $id], ['login' => $person?->login ?? "GitHub #$id", 'role' => $data['role'], 'state' => $state]);
            if ($state === 'blocked') {
                W::table('tickets')->where('owner', $id)->update(['owner' => null]);
            }
            W::audit('Участник #'.$id.' · '.['lead' => 'руководитель', 'developer' => 'разработчик', 'blocked' => 'доступ закрыт'][$data['role']]);
        });

        return back()->with('notice', $state === 'invited' ? 'Приглашение создано. Передайте участнику ссылку '.url('/login') : 'Состав команды обновлён');
    }

    public function read(): RedirectResponse
    {
        abort_unless(TeamController::allowed(request()), 403);
        Bulletin::mark(W::actor(), Bulletin::items(W::actor()));

        return back();
    }
}
