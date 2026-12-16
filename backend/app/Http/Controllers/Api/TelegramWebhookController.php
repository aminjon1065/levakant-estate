<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\SendTelegram;
use App\Services\Telegram\TelegramLinker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TelegramWebhookController extends Controller
{
    public function __invoke(Request $request, TelegramLinker $linker): JsonResponse
    {
        $secret = (string) config('services.telegram.webhook_secret');
        abort_if($secret === '' || ! hash_equals($secret, (string) $request->header('X-Telegram-Bot-Api-Secret-Token')), 403);

        // После проверки секрета всегда 200, иначе Telegram будет повторять обновление.
        $message = $request->input('message');
        $text = is_array($message) ? ($message['text'] ?? null) : null;
        $chat = is_array($message) ? ($message['chat'] ?? null) : null;

        if (is_string($text) && is_array($chat) && ($chat['type'] ?? null) === 'private'
            && is_scalar($chat['id'] ?? null)
            && preg_match('/^\/start\s+(\S+)\s*$/', $text, $m)) {
            $chatId = (string) $chat['id'];
            $user = $linker->complete($m[1], $chatId);

            SendTelegram::dispatch('chat:'.$chatId, $user !== null
                ? 'Готово: уведомления системы продаж Retan Plaza будут приходить сюда.'
                : 'Ссылка устарела. Получите новую в админке: Telegram → Привязать.');
        }

        return response()->json(['ok' => true]);
    }
}
