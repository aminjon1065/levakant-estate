<?php

namespace App\Services;

use App\Models\Client;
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

            $this->releaseClients($user);
        });
    }

    /** Возврат доступа клиентов не возвращает: их уже могли взять другие менеджеры. */
    public function unblock(User $user): void
    {
        $user->forceFill(['blocked_at' => null])->save();

        activity()->performedOn($user)->causedBy(auth()->user())->event('unblocked')->log('доступ открыт');
    }

    /**
     * Клиенты сотрудника становятся неназначенными: их новые заявки попадают в «Неназначенные»
     * у всех менеджеров и в общую группу Telegram, и любой менеджер может их взять.
     * Строки блокируются по порядку id; одна запись журнала на клиента (обычная запись об изменении не пишется).
     */
    private function releaseClients(User $user): void
    {
        $clients = Client::where('manager_id', $user->id)->orderBy('id')->lockForUpdate()->get();
        if ($clients->isEmpty()) {
            return;
        }

        Client::whereKey($clients->modelKeys())->update(['manager_id' => null]);

        foreach ($clients as $client) {
            activity()->performedOn($client)->causedBy(auth()->user())->event('manager_released')
                ->withProperties(['manager_id' => $user->id])
                ->log('ответственный снят: доступ сотрудника закрыт');
        }
    }
}
