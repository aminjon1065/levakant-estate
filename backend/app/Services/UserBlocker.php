<?php

namespace App\Services;

use App\Models\User;
use App\Services\Telegram\TelegramLinker;
use Illuminate\Support\Facades\DB;

/** Закрытие и возврат доступа сотрудника: без удаления, чтобы сделки сохранили автора. */
class UserBlocker
{
    public function __construct(private TelegramLinker $telegram) {}

    public function block(User $user): void
    {
        DB::transaction(function () use ($user) {
            $user->forceFill(['blocked_at' => now(), 'telegram_link_hash' => null, 'telegram_link_expires_at' => null])->save();

            if (filled($user->telegram_chat_id)) {
                $this->telegram->unlink($user);
            }

            activity()->performedOn($user)->causedBy(auth()->user())->event('blocked')->log('доступ закрыт');
        });
    }

    public function unblock(User $user): void
    {
        $user->forceFill(['blocked_at' => null])->save();

        activity()->performedOn($user)->causedBy(auth()->user())->event('unblocked')->log('доступ открыт');
    }
}
