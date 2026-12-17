<?php

namespace App\Listeners;

use App\Events\BookingEndingSoon;
use App\Events\BookingExpired;
use App\Events\BookingNeedsDecision;
use App\Events\ContactDue;
use App\Events\DealActivated;
use App\Events\DealSubmitted;
use App\Events\LeadReceived;
use App\Jobs\SendTelegram;
use App\Services\Telegram\TelegramClient;
use App\Services\Telegram\TelegramMessages;
use Illuminate\Events\Dispatcher;
use Throwable;

/**
 * Работает сразу, в запросе, и только ставит сообщения в очередь:
 * сбой Telegram не должен мешать сохранить заявку, бронь или сделку.
 * При выключенном Telegram ничего не ставит в очередь.
 */
class TelegramNotifier
{
    public function __construct(private TelegramClient $telegram) {}

    /** @return array<class-string, string> */
    public function subscribe(Dispatcher $events): array
    {
        return [
            LeadReceived::class => 'onLeadReceived',
            BookingExpired::class => 'onBookingExpired',
            DealActivated::class => 'onDealActivated',
            DealSubmitted::class => 'onDealSubmitted',
            BookingNeedsDecision::class => 'onBookingNeedsDecision',
            BookingEndingSoon::class => 'onBookingEndingSoon',
            ContactDue::class => 'onContactDue',
        ];
    }

    public function onLeadReceived(LeadReceived $event): void
    {
        $this->safely(function () use ($event) {
            $managerId = $event->lead->client?->manager_id;

            $this->queue('group', TelegramMessages::newLead($event->lead, $managerId !== null));

            if ($managerId !== null) {
                $this->queue("user-only:{$managerId}", TelegramMessages::newLead($event->lead, false));
            }
        });
    }

    public function onBookingExpired(BookingExpired $event): void
    {
        $this->safely(fn () => $this->queue('group', TelegramMessages::bookingExpired($event->booking)));
    }

    public function onDealActivated(DealActivated $event): void
    {
        $this->safely(fn () => $this->queue('group', TelegramMessages::dealActivated($event->deal)));
    }

    public function onDealSubmitted(DealSubmitted $event): void
    {
        $this->safely(fn () => $this->queue('directors', TelegramMessages::dealNeedsApproval($event->deal)));
    }

    public function onBookingNeedsDecision(BookingNeedsDecision $event): void
    {
        $this->safely(fn () => $this->queue('directors', TelegramMessages::bookingNeedsDecision($event->booking)));
    }

    public function onBookingEndingSoon(BookingEndingSoon $event): void
    {
        $this->safely(fn () => $this->queue($this->ownerOrGroup($event->booking->client?->manager_id), TelegramMessages::bookingEndingSoon($event->booking)));
    }

    public function onContactDue(ContactDue $event): void
    {
        $this->safely(function () use ($event) {
            $client = $event->client;
            $owner = $client->manager;

            // Телефон чужого клиента в группу не попадает: полный номер только владельцу в личный чат.
            // У сотрудника с закрытым доступом личного чата нет (SendTelegram ему не пишет) — как у непривязанного.
            if ($owner === null) {
                $this->queue('group', TelegramMessages::contactDue($client, false));
            } elseif (filled($owner->telegram_chat_id) && ! $owner->isBlocked()) {
                $this->queue("user-only:{$owner->id}", TelegramMessages::contactDue($client, false));
            } else {
                $this->queue('group', TelegramMessages::contactDue($client, true));
            }
        });
    }

    private function ownerOrGroup(?int $managerId): string
    {
        return $managerId !== null ? "user:{$managerId}" : 'group';
    }

    private function queue(string $recipient, string $html): void
    {
        if ($this->telegram->enabled()) {
            SendTelegram::dispatch($recipient, $html);
        }
    }

    /** Любая ошибка сборки сообщения или очереди не должна отменять сохранение. */
    private function safely(callable $work): void
    {
        try {
            $work();
        } catch (Throwable $e) {
            report($e);
        }
    }
}
