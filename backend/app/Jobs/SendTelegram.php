<?php

namespace App\Jobs;

use App\Enums\Role;
use App\Models\User;
use App\Services\Telegram\TelegramClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendTelegram implements ShouldQueue
{
    use Queueable;

    public int $tries = 6;

    /**
     * @param  string  $recipient  group | directors | user:{id} (нет чата — группа) | user-only:{id} (нет чата — не отправлять) | chat:{id}
     */
    public function __construct(public string $recipient, public string $html) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [30, 120, 600, 1800, 3600];
    }

    public function handle(TelegramClient $telegram): void
    {
        if (! $telegram->enabled()) {
            return;
        }

        if ($this->recipient === 'directors') {
            $chats = User::where('role', Role::Director)->whereNull('blocked_at')->whereNotNull('telegram_chat_id')->where('telegram_chat_id', '!=', '')
                ->pluck('telegram_chat_id')->all();

            if (count($chats) > 1) {
                // Каждому — своей задачей: сбой одного чата не повторяет отправку остальным.
                foreach ($chats as $chat) {
                    self::dispatch('chat:'.$chat, $this->html);
                }

                return;
            }

            $telegram->send($chats[0] ?? $telegram->groupChatId(), $this->html);

            return;
        }

        if (str_starts_with($this->recipient, 'user-only:')) {
            // Личные данные клиента: без чата у пользователя не отправляем никуда, в группу тоже.
            $chat = self::chatOf(User::find((int) substr($this->recipient, 10)));

            if (filled($chat)) {
                $telegram->send($chat, $this->html);
            }

            return;
        }

        $telegram->send($this->chatId($telegram), $this->html);
    }

    private function chatId(TelegramClient $telegram): string
    {
        if (str_starts_with($this->recipient, 'chat:')) {
            return substr($this->recipient, 5);
        }

        if (str_starts_with($this->recipient, 'user:')) {
            $chat = self::chatOf(User::find((int) substr($this->recipient, 5)));

            return filled($chat) ? $chat : $telegram->groupChatId();
        }

        return $telegram->groupChatId();
    }

    /** У закрывшего доступ чата нет, даже если привязка осталась. */
    private static function chatOf(?User $user): ?string
    {
        return $user === null || $user->isBlocked() ? null : $user->telegram_chat_id;
    }
}
