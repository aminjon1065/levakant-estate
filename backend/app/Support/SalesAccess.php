<?php

namespace App\Support;

use App\Enums\DealStatus;
use App\Enums\Role;
use App\Models\Booking;
use App\Models\Client;
use App\Models\Deal;
use App\Models\User;

class SalesAccess
{
    public static function canWorkClient(User $user, Client $client): bool
    {
        if ($client->erased_at !== null) {
            return false;
        }

        return match ($user->role) {
            Role::Director => true,
            Role::Manager => $client->manager_id === null || $client->manager_id === $user->id,
            default => false,
        };
    }

    /** Руководитель — любую бронь, менеджер — бронь своего клиента. */
    public static function canManageBooking(User $user, Booking $booking): bool
    {
        return match ($user->role) {
            Role::Director => true,
            Role::Manager => $booking->client->manager_id === $user->id,
            default => false,
        };
    }

    /** Руководитель — сделку на согласовании или действующую, менеджер — только свою сделку на согласовании. */
    public static function canEditDeal(User $user, Deal $deal): bool
    {
        return match ($user->role) {
            Role::Director => in_array($deal->status, [DealStatus::Pending, DealStatus::Active], true),
            Role::Manager => $deal->status === DealStatus::Pending && $deal->created_by === $user->id,
            default => false,
        };
    }
}
