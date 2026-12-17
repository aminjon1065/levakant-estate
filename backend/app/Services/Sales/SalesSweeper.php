<?php

namespace App\Services\Sales;

use App\Enums\BookingStatus;
use App\Enums\DealStatus;
use App\Events\BookingEndingSoon;
use App\Events\BookingExpired;
use App\Events\BookingNeedsDecision;
use App\Events\ContactDue;
use App\Exceptions\ActionRefused;
use App\Models\Booking;
use App\Models\Client;
use App\Services\Bookings\BookingService;
use Closure;
use Throwable;

/** Запускается планировщиком: снимает истёкшие брони и поднимает события-напоминания (каждое — один раз). */
class SalesSweeper
{
    public function __construct(private BookingService $bookings) {}

    /** @return array{expired: int, to_decide: int, ending: int, contacts: int} */
    public function run(): array
    {
        return [
            'expired' => $this->expire(),
            'to_decide' => $this->askToDecide(),
            'ending' => $this->warnEnding(),
            'contacts' => $this->remindContacts(),
        ];
    }

    private function expire(): int
    {
        $count = 0;
        $candidates = Booking::where('status', BookingStatus::Active->value)
            ->where('expires_at', '<=', now())
            ->whereNull('deposit_amount')
            ->whereDoesntHave('deals', fn ($q) => $q->where('status', DealStatus::Pending->value))
            ->get();

        foreach ($candidates as $booking) {
            $this->safely(function () use ($booking, &$count) {
                $this->bookings->expire($booking);
                $count++;
                BookingExpired::dispatch($booking);
            });
        }

        return $count;
    }

    private function askToDecide(): int
    {
        $count = 0;
        $candidates = Booking::where('status', BookingStatus::Active->value)
            ->where('expires_at', '<=', now())
            ->whereNotNull('deposit_amount')
            ->whereNull('decide_notified_at')
            // Пока сделка из брони на согласовании, бронь не снять (BookingService::assertNoPendingDeal) — спросим после решения по сделке.
            ->whereDoesntHave('deals', fn ($q) => $q->where('status', DealStatus::Pending->value))
            ->get();

        foreach ($candidates as $booking) {
            $this->safely(function () use ($booking, &$count) {
                if ($this->claim(Booking::whereKey($booking->id), 'decide_notified_at')) {
                    BookingNeedsDecision::dispatch($booking);
                    $count++;
                }
            });
        }

        return $count;
    }

    private function warnEnding(): int
    {
        $count = 0;
        $candidates = Booking::where('status', BookingStatus::Active->value)
            ->where('expires_at', '>', now())
            ->where('expires_at', '<=', now()->addDay())
            ->whereNull('reminded_at')
            ->get();

        foreach ($candidates as $booking) {
            $this->safely(function () use ($booking, &$count) {
                if ($this->claim(Booking::whereKey($booking->id), 'reminded_at')) {
                    BookingEndingSoon::dispatch($booking);
                    $count++;
                }
            });
        }

        return $count;
    }

    private function remindContacts(): int
    {
        $count = 0;
        $candidates = Client::notErased()
            ->where('next_contact_at', '<=', now())
            ->whereNull('contact_reminded_at')
            ->get();

        foreach ($candidates as $client) {
            $this->safely(function () use ($client, &$count) {
                // Запросом, не save(): сохранение модели сбросило бы отметку и попало бы в журнал.
                if ($this->claim(Client::whereKey($client->id)->whereNull('erased_at'), 'contact_reminded_at')) {
                    ContactDue::dispatch($client);
                    $count++;
                }
            });
        }

        return $count;
    }

    /**
     * Сбой одной записи не останавливает обход: отказ правила продаж — пропуск (запись успела измениться),
     * любая другая ошибка уходит в лог через report(), а обход продолжается со следующей записи.
     */
    private function safely(Closure $step): void
    {
        try {
            $step();
        } catch (ActionRefused) {
            // Бронь изменилась между выборкой и блокировкой — следующий запуск увидит её как есть.
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** Атомарно занимает отметку «уже сообщили»: true получает только один из пересекающихся запусков. */
    private function claim($query, string $column): bool
    {
        return $query->whereNull($column)->update([$column => now()]) === 1;
    }
}
