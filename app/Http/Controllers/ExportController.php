<?php

namespace App\Http\Controllers;

use App\Dashboard;
use Illuminate\Http\Request;

class ExportController extends Controller
{
    public function __invoke(Request $request, Dashboard $dashboard)
    {
        abort_unless(TeamController::allowed($request), 403);
        $d = $dashboard->data($request);
        $project = $d['project'] ? $d['projects'][$d['project']]->slug : 'Все';
        $name = 'pulse-'.now()->toDateString().'-'.$d['days'].'d.csv';

        return response()->streamDownload(function () use ($d, $project) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            $write = fn (...$row) => fputcsv($out, $row, ';', '"', '');
            $write('Репозиторий', 'Дней', 'Очередь', 'От 24 ч', 'Медиана ревью', 'Слито PR', 'Успешные CI', 'Ошибки CI', 'Успех CI (%)');
            $write(preg_match('/^[=+\-@]/', $project) ? "'".$project : $project, $d['days'], $d['queue']->count(), $d['late'], $d['review'], $d['merged']->count(), $d['passed'], $d['errors']->count(), $d['rate'] ?? 'Нет данных');
            $write();
            $write('Коммиты за период', $d['commits']->count());
            foreach ($d['authors'] as $login => $count) {
                $write("'@".$login, $count);
            }
            $write('Дата (UTC)', 'Слито PR');
            foreach (array_values($d['series']) as $offset => $count) {
                $write($d['start']->addDays($offset)->toDateString(), $count);
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }
}
