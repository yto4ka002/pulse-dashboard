<?php

namespace App;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

class Telegram
{
    public function deliver(): bool
    {
        $token = config('dashboard.bot');
        $chat = config('dashboard.chat');
        if (config('dashboard.demo') || ! $token || ! $chat) {
            return false;
        }

        return (bool) Cache::lock('telegram-delivery', 300)->get(function () use ($token, $chat) {
            $recipient = 'telegram:'.$chat;
            $items = Bulletin::items($recipient)->where('seen', false)->whereIn('label', ['Просрочено', 'Срок близко', 'Ошибка CI'])->take(10)->values();
            if ($items->isEmpty()) {
                return true;
            }
            $text = $items->map(fn ($i) => $i['label'].' · '.mb_substr($i['text'], 0, 180))->implode("\n");
            try {
                $response = Http::withoutRedirecting()->timeout(10)->post("https://api.telegram.org/bot{$token}/sendMessage", ['chat_id' => $chat, 'text' => "Pulse\n".$text, 'link_preview_options' => ['is_disabled' => true]]);
                if (! $response->successful() || $response->json('ok') !== true) {
                    return false;
                }
                Bulletin::mark($recipient, $items);

                return true;
            } catch (Throwable) {
                return false;
            }
        });
    }
}
