<?php

namespace App\Services\Telegram;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class TelegramClient
{
    /** Есть токен бота и чат группы; иначе уведомления выключены. */
    public function enabled(): bool
    {
        return filled(config('services.telegram.token')) && filled(config('services.telegram.group_chat_id'));
    }

    public function groupChatId(): string
    {
        return (string) config('services.telegram.group_chat_id');
    }

    public function send(string $chatId, string $html): void
    {
        $response = Http::asJson()->timeout(10)->post('https://api.telegram.org/bot'.config('services.telegram.token').'/sendMessage', [
            'chat_id' => $chatId,
            'text' => $html,
            'parse_mode' => 'HTML',
            'disable_web_page_preview' => true,
        ]);

        if (! $response->successful() || $response->json('ok') !== true) {
            // Токен в адресе запроса в сообщение не попадает.
            throw new RuntimeException('Telegram: отправка не удалась, код '.$response->status().', '.($response->json('description') ?? 'без описания'));
        }
    }
}
