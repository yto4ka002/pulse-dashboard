<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class WorkspaceSeeder extends Seeder
{
    public function run(): void
    {
        if (DB::table('cycles')->where('demo', true)->exists()) {
            return;
        }
        DB::transaction(function () {
            $cycle = DB::table('cycles')->insertGetId(['demo' => true, 'title' => 'Спринт 01 · Первый релиз', 'starts' => today()->subDays(5), 'ends' => today()->addDays(8)]);
            $ids = ['249853300', '249831301', '370141547'];
            foreach (['Проверить выгрузку отчёта', 'Уточнить права участников', 'Сверстать карточки профиля', 'Согласовать дату релиза', 'Обновить кэш метрик', 'Проверить мобильное меню', 'Подготовить план спринта', 'Настроить сборку CI', 'Добавить тёмную тему'] as $i => $title) {
                DB::table('tickets')->insert(['demo' => true, 'cycle_id' => $cycle, 'title' => $title, 'owner' => $ids[$i % 3], 'stage' => ['todo', 'doing', 'review', 'done'][$i % 4], 'priority' => ['high', 'normal', 'low'][$i % 3], 'due' => today()->addDays($i - 1), 'created_at' => now()->subDays(3), 'updated_at' => now(), 'completed' => $i % 4 === 3 ? now() : null]);
            }
            DB::table('agenda')->insert(['demo' => true, 'title' => 'Планирование команды', 'kind' => 'meeting', 'day' => today(), 'time' => '10:30']);
            DB::table('agenda')->insert(['demo' => true, 'title' => 'Pulse 1.0', 'kind' => 'release', 'day' => today()->addDays(6), 'time' => '14:00']);
        });
    }
}
