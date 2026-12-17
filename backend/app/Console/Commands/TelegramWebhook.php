<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class TelegramWebhook extends Command
{
    protected $signature = 'telegram:webhook';

    protected $description = 'Регистрирует вебхук бота Telegram';

    public function handle(): int
    {
        $token = (string) config('services.telegram.token');
        if ($token === '') {
            $this->error('Не задан TELEGRAM_BOT_TOKEN — вебхук не зарегистрирован.');

            return self::FAILURE;
        }

        $response = Http::asJson()->timeout(10)->post("https://api.telegram.org/bot{$token}/setWebhook", [
            'url' => rtrim((string) config('app.url'), '/').'/api/telegram/webhook',
            'secret_token' => (string) config('services.telegram.webhook_secret'),
            'allowed_updates' => ['message'],
        ]);

        $this->line($response->body());

        return $response->successful() && $response->json('ok') === true ? self::SUCCESS : self::FAILURE;
    }
}
