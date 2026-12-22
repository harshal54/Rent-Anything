<?php

namespace App\Enums;

enum BookingStatus: string
{
    case PENDING_PAYMENT = 'pending_payment';
    case PAYMENT_COMPLETED = 'payment_completed';
    case PENDING_OWNER_APPROVAL = 'pending_owner_approval';
    case CONFIRMED = 'confirmed';
    case READY_FOR_PICKUP = 'ready_for_pickup';
    case RENTED_OUT = 'rented_out';
    case RETURN_PENDING = 'return_pending';
    case COMPLETED = 'completed';
    case CANCELLED = 'cancelled';
    case REJECTED = 'rejected';
    case OVERDUE = 'overdue';
    case DISPUTED = 'disputed';

    /**
     * Controlled state transitions for the booking state machine.
     *
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::PENDING_PAYMENT => [self::PAYMENT_COMPLETED, self::CANCELLED],
            self::PAYMENT_COMPLETED => [self::PENDING_OWNER_APPROVAL, self::CONFIRMED, self::CANCELLED],
            self::PENDING_OWNER_APPROVAL => [self::CONFIRMED, self::REJECTED, self::CANCELLED],
            self::CONFIRMED => [self::READY_FOR_PICKUP, self::RENTED_OUT, self::CANCELLED],
            self::READY_FOR_PICKUP => [self::RENTED_OUT, self::CANCELLED],
            self::RENTED_OUT => [self::RETURN_PENDING, self::OVERDUE, self::DISPUTED],
            self::RETURN_PENDING => [self::COMPLETED, self::OVERDUE, self::DISPUTED],
            self::OVERDUE => [self::RETURN_PENDING, self::COMPLETED, self::DISPUTED],
            self::DISPUTED => [self::COMPLETED, self::CANCELLED],
            self::COMPLETED, self::CANCELLED, self::REJECTED => [],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->allowedTransitions(), true);
    }

    /**
     * Statuses that reserve product inventory on overlapping dates.
     *
     * @return list<string>
     */
    public static function inventoryLockingValues(): array
    {
        return [
            self::PAYMENT_COMPLETED->value,
            self::PENDING_OWNER_APPROVAL->value,
            self::CONFIRMED->value,
            self::READY_FOR_PICKUP->value,
            self::RENTED_OUT->value,
            self::RETURN_PENDING->value,
            self::OVERDUE->value,
            self::DISPUTED->value,
        ];
    }
}
