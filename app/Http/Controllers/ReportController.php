<?php

namespace App\Http\Controllers;

use App\Bulletin;
use App\Daily;
use App\Dashboard;
use App\Workspace;
use Dompdf\Dompdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class ReportController extends Controller
{
    public function pdf(Request $r, Dashboard $dashboard): Response
    {
        abort_unless(TeamController::allowed($r), 403);
        $data = $dashboard->data($r);
        $pdf = new Dompdf(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'isJavascriptEnabled' => false, 'defaultFont' => 'DejaVu Sans']);
        $pdf->loadHtml(view('pdf', $data + ['daily' => Daily::history()->first()])->render(), 'UTF-8');
        $pdf->setPaper('A4');
        $pdf->render();

        return response($pdf->output(), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="pulse-'.today()->toDateString().'.pdf"', 'Cache-Control' => 'private,no-store']);
    }

    public function search(Request $r): JsonResponse
    {
        abort_unless(TeamController::allowed($r), 403);
        $query = mb_strtolower(trim($r->validate(['q' => 'required|string|max:100'])['q']));
        $items = collect();
        $add = function (string $text, string $link) use ($items, $query) {
            if (str_contains(mb_strtolower($text), $query)) {
                $items->push(compact('text', 'link'));
            }
        };
        foreach (['board' => 'Доска', 'sprints' => 'Спринты', 'team' => 'Команда', 'calendar' => 'Календарь', 'notifications' => 'Уведомления', 'reports' => 'Отчёты', 'history' => 'Журнал'] as $path => $title) {
            $add($title, '/'.$path);
        }
        foreach (Workspace::members()->where('state', '!=', 'blocked') as $p) {
            $add($p->login, '/team#member-'.$p->github);
        }
        foreach (Workspace::table('tickets')->get() as $t) {
            $add("Задача #$t->id · $t->title", '/board#ticket-'.$t->id);
        }
        foreach (Workspace::table('cycles')->get() as $s) {
            $add("Спринт · $s->title", '/sprints#cycle-'.$s->id);
        }
        foreach (Workspace::table('agenda')->get() as $e) {
            $add("$e->day · $e->title", '/calendar?month='.substr($e->day, 0, 7).'#event-'.$e->id);
        }
        $projects = Bulletin::projects();
        foreach ($projects as $id => $slug) {
            $add($slug, '/?project='.$id);
        }
        foreach (DB::table('pulls')->whereIn('project_id', $projects->keys())->where(fn ($q) => $q->whereNotNull('merged')->orWhere('waiting', 1))->get() as $p) {
            $add("PR #$p->number · $p->title", config('dashboard.demo') ? '/?days=30&tab='.($p->waiting ? 'queue' : 'merged').'#activity' : 'https://github.com/'.$projects[$p->project_id].'/pull/'.$p->number);
        }

        return response()->json($items->take(24)->values());
    }
}
