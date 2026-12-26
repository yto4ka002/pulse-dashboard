<?php

namespace App;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class Workspace
{
    public const STAGES = ['todo' => 'К выполнению', 'doing' => 'В работе', 'review' => 'На проверке', 'done' => 'Готово'];

    public const PRIORITIES = ['high' => 'Высокий', 'normal' => 'Средний', 'low' => 'Низкий'];

    public const DEMO = ['249853300' => 'yto4ka002', '249831301' => 'Lectios-name', '370141547' => 'qqqqzzzzm'];

    public static function table(string $name): Builder
    {
        return DB::table($name)->where('demo', config('dashboard.demo'));
    }

    public static function localAccess(): bool
    {
        return config('dashboard.local_access') && ! config('dashboard.demo') && app()->environment('local')
            && PHP_SAPI === 'cli-server' && ! config('dashboard.client') && ! config('dashboard.secret')
            && (request()->server('REMOTE_ADDR') === '127.0.0.1' || config('dashboard.container'))
            && in_array(request()->getHost(), ['127.0.0.1', 'localhost'], true)
            && ! request()->headers->has('X-Forwarded-For') && ! request()->headers->has('Forwarded');
    }

    public static function actor(): string
    {
        if (self::localAccess()) {
            return 'local';
        }

        return config('dashboard.demo') ? '249853300' : (string) session('github_id');
    }

    public static function adminId(): string
    {
        if (config('dashboard.demo')) {
            return '249853300';
        }

        $owner = (string) config('dashboard.owner');

        if ($owner !== '' && (in_array($owner, config('dashboard.members'), true)
            || self::table('people')->where('github', $owner)->whereIn('state', ['invited', 'active'])->exists())) {
            return $owner;
        }

        return trim((string) config('dashboard.lead'));
    }

    public static function members(): Collection
    {
        $list = collect();
        $ids = config('dashboard.demo') ? array_keys(self::DEMO) : config('dashboard.members');
        foreach ($ids as $id) {
            $list[$id] = (object) ['github' => (string) $id, 'login' => self::DEMO[$id] ?? "GitHub #$id", 'role' => 'developer', 'state' => 'active'];
        }
        foreach (self::table('people')->get() as $person) {
            $list[$person->github] = $person;
        }
        if ($owner = $list->get(self::adminId())) {
            $owner->role = 'lead';
            $owner->state = 'active';
        }

        return $list;
    }

    public static function manager(): bool
    {
        return self::localAccess() || self::members()->get(self::actor())?->role === 'lead';
    }

    public static function audit(string $message): void
    {
        self::table('journal')->insert(['demo' => config('dashboard.demo'), 'actor' => self::actor(), 'message' => $message, 'created_at' => now()]);
    }

    public static function signIn(string $id, ?string $login): bool
    {
        if (! $id || config('dashboard.demo')) {
            return false;
        }
        $person = self::members()->get($id);
        if (! $person || $person->state === 'blocked') {
            return false;
        }
        if ($login) {
            self::table('people')->updateOrInsert(['demo' => false, 'github' => $id], ['login' => $login, 'role' => $person->role, 'state' => 'active']);
        }

        return true;
    }
}
