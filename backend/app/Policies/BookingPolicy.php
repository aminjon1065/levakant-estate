<?php

namespace App\Policies;

use App\Models\Booking;
use App\Models\User;
use App\Support\SalesAccess;

class BookingPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isDirector() || $user->isManager();
    }

    public function view(User $user, Booking $booking): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, Booking $booking): bool
    {
        return false;
    }

    public function extend(User $user, Booking $booking): bool
    {
        return $this->manage($user, $booking);
    }

    public function cancel(User $user, Booking $booking): bool
    {
        return $this->manage($user, $booking);
    }

    public function deposit(User $user, Booking $booking): bool
    {
        return $booking->isActive() && SalesAccess::canManageBooking($user, $booking);
    }

    /** Бронь с задатком после срока продлевает или снимает только руководитель. */
    private function manage(User $user, Booking $booking): bool
    {
        return $booking->isActive()
            && SalesAccess::canManageBooking($user, $booking)
            && ($user->isDirector() || ! $booking->needsDecision());
    }

    public function delete(User $user, Booking $booking): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
