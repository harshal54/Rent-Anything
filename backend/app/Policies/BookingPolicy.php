<?php

namespace App\Policies;

use App\Models\Booking;
use App\Models\User;

class BookingPolicy
{
    public function view(User $user, Booking $booking): bool
    {
        return $user->isAdmin()
            || (int) $booking->buyer_id === (int) $user->id
            || (int) $booking->owner_id === (int) $user->id;
    }

    public function cancel(User $user, Booking $booking): bool
    {
        return $user->isAdmin() || (int) $booking->buyer_id === (int) $user->id;
    }

    public function extend(User $user, Booking $booking): bool
    {
        return (int) $booking->buyer_id === (int) $user->id;
    }

    public function manageAsOwner(User $user, Booking $booking): bool
    {
        return (int) $booking->owner_id === (int) $user->id && $user->isOwner();
    }

    public function dispute(User $user, Booking $booking): bool
    {
        return (int) $booking->buyer_id === (int) $user->id
            || (int) $booking->owner_id === (int) $user->id;
    }
}
