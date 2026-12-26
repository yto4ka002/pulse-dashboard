<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(WorkspaceSeeder::class);
        $now = now();
        $names = ['Фильтры по периоду в отчёте', 'Кэширование ответов API', 'Состояния загрузки графика', 'Проверка прав участника', 'Мобильная навигация', 'Обновление схемы данных'];
        DB::transaction(function () use ($now, $names) {
            DB::table('projects')->where('demo', true)->delete();
            foreach (['demo/dashboard', 'demo/core-api', 'demo/infra'] as $i => $slug) {
                $id = DB::table('projects')->insertGetId(['slug' => $slug, 'demo' => true, 'synced_at' => $now]);
                $recent = [2, 5, 4, 8, 6, 3, 7, 5, 9, 4, 6, 10, 7, 4];
                for ($day = 0; $day < 60; $day++) {
                    $count = $recent[$day] ?? ($day * 5 + 2) % 8;
                    for ($j = 0; $j < $count; $j++) {
                        if (($j + $day) % 3 !== $i) {
                            continue;
                        }
                        $n = 10 * $day + $j;
                        $end = $now->copy()->subDays($day)->startOfDay()->addMinutes(min(80 * $j, $now->hour * 60));
                        $opened = $end->copy()->subHours(10);
                        DB::table('pulls')->insert(['project_id' => $id, 'number' => 900 - $n, 'title' => $names[$n % 6], 'author' => ['qqqqzzzzm', 'Lectios-name', 'yto4ka002'][$i], 'waiting' => false, 'opened' => $opened, 'reviewed' => $opened->copy()->addMinutes(40 + ($n * 31) % 420), 'merged' => $end]);
                        DB::table('runs')->insert(['project_id' => $id, 'run' => 1200 - $n, 'attempt' => 1, 'workflow' => ['Blade UI', 'PHPUnit', 'Build'][$i], 'result' => $n % 13 === 0 ? 'failure' : 'success', 'finished' => $end]);
                    }
                }
                foreach ([$i, $i + 3] as $k) {
                    DB::table('pulls')->insert(['project_id' => $id, 'number' => 910 + $k, 'title' => $names[$k], 'author' => ['qqqqzzzzm', 'Lectios-name', 'yto4ka002'][$i], 'waiting' => true, 'opened' => $now->copy()->subHours([32, 26, 17, 9, 4, 1][$k])]);
                }
            }
        });
    }
}
