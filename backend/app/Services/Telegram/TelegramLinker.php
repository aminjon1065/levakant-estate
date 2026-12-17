<?php

namespace App\Services\Telegram;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Привязка личного чата Telegram к пользователю через одноразовую ссылку на бота. */
class TelegramLinker
{
    private const TTL_MINUTES = 15;

    /** Выдаёт новую ссылку; прежний код перестаёт действовать. В базе — только sha256 кода. */
    public function start(User $user): string
    {
        $code = Str::random(24);

        $user->forceFill([
            'telegram_link_hash' => hash('sha256', $code),
            'telegram_link_expires_at' => now()->addMinutes(self::TTL_MINUTES),
        ])->save();

        return 'https://t.me/'.config('services.telegram.bot_username').'?start='.$code;
    }

    /** Привязывает чат по коду; null — код неизвестен, использован или устарел. */
    public function complete(string $code, string $chatId): ?User
    {
        return DB::transaction(function () use ($code, $chatId) {
            $user = User::query()
                ->where('telegram_link_hash', hash('sha256', $code))
                ->where('telegram_link_expires_at', '>', now())
                ->lockForUpdate()
                ->first();

            if ($user === null || $user->isBlocked()) {
                return null;
            }

            // Один чат — один пользователь: чужие уведомления сюда не пойдут.
            User::query()->where('telegram_chat_id', $chatId)->where('id', '!=', $user->id)->get()
                ->each(fn (User $other) => $this->unlink($other));

            $user->forceFill([
                'telegram_chat_id' => $chatId,
                'telegram_link_hash' => null,
                'telegram_link_expires_at' => null,
            ])->save();

            activity()->performedOn($user)->causedBy($user)->event('telegram_linked')->log('telegram привязан');

            return $user;
        });
    }

    public function unlink(User $user): void
    {
        $user->forceFill(['telegram_chat_id' => null])->save();

        activity()->performedOn($user)->causedBy(auth()->user() ?? $user)->event('telegram_unlinked')->log('telegram отвязан');
    }
}
