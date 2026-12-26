<?php

namespace App;

use DomainException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

final class GeminiSummary
{
    public function generate(array $data): string
    {
        $key = config('dashboard.gemini');
        $model = config('dashboard.model');
        if (! $key || ! preg_match('/^gemini-[a-zA-Z0-9.-]+$/D', $model)) {
            throw new DomainException('Настройте Gemini на сервере.');
        }
        if (! $data['updated']) {
            throw new DomainException('Сначала обновите данные GitHub.');
        }
        $numbers = [
            'days' => $data['days'], 'stale' => $data['failed'], 'commits' => $data['commits']->count(), 'authors' => $data['authors']->count(),
            'merged' => $data['merged']->count(), 'previous_merged' => $data['previous'], 'waiting_now' => $data['queue']->count(), 'late_reviews' => $data['late'],
            'ci_runs' => $data['total'], 'ci_errors' => $data['errors']->count(), 'health' => $data['score'],
            'team_open_tasks' => Workspace::table('tickets')->where('stage', '!=', 'done')->count(),
            'team_overdue_tasks' => Workspace::table('tickets')->where('stage', '!=', 'done')->where('due', '<', today()->toDateString())->count(),
        ];
        $json = json_encode($numbers, JSON_THROW_ON_ERROR);

        return Cache::remember('gemini:'.hash('sha256', $model.$json), 900, function () use ($json, $model, $key) {
            $prompt = 'Составь короткую сводку для команды разработки по агрегатам GitHub и Pulse. По-русски, без Markdown. Три коротких абзаца до 90 слов суммарно. Итог периода, риск, один конкретный следующий шаг. Не оценивай людей и не выдумывай причины или события. Если ci_runs равен 0, данных о сборках нет. Ноль слияний не означает отсутствие работы. Задачи относятся ко всей команде. Если stale=true, сообщи об устаревших данных. Показатели '.$json;
            try {
                $response = Http::acceptJson()->withoutRedirecting()->connectTimeout(6)->timeout(35)->withHeaders(['x-goog-api-key' => $key])
                    ->post('https://generativelanguage.googleapis.com/v1beta/models/'.$model.':generateContent', [
                        'contents' => [['role' => 'user', 'parts' => [['text' => $prompt]]]],
                        'generationConfig' => ['maxOutputTokens' => 1800],
                    ]);
            } catch (\Throwable) {
                throw new DomainException('Нет соединения с Gemini. Повторите позже.');
            }
            if (! $response->successful()) {
                throw new DomainException(match ($response->status()) {
                    429 => 'Лимит Gemini исчерпан. Проверьте квоту в AI Studio.',
                    400,403 => 'Google отклонил запрос. Проверьте доступ к модели и ключ в AI Studio.',
                    404 => 'Модель Gemini недоступна. Проверьте GEMINI_MODEL.',
                    default => 'Сервис Gemini временно недоступен.',
                });
            }
            $text = trim(collect($response->json('candidates.0.content.parts', []))->reject(fn ($part) => $part['thought'] ?? false)->pluck('text')->implode("\n"));
            if ($text === '') {
                throw new DomainException('Gemini не вернул текст. Повторите позже.');
            }

            return $text;
        });
    }
}
