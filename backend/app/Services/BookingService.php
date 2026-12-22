<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\ProductStatus;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\BookingStatusHistory;
use App\Models\Dispute;
use App\Models\Product;
use App\Models\RentalReturn;
use App\Models\User;
use App\Notifications\BookingStatusNotification;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BookingService
{
    public function __construct(
        private readonly AvailabilityService $availabilityService,
        private readonly PricingService $pricingService,
        private readonly CommissionService $commissions,
    ) {}

    /**
     * Create a booking atomically with pessimistic product locking to prevent double bookings.
     *
     * @throws ValidationException
     */
    public function createBooking(
        User $buyer,
        Product $product,
        CarbonInterface $startAt,
        CarbonInterface $endAt,
        int $quantity = 1
    ): Booking {
        if ((int) $product->owner_id === (int) $buyer->id) {
            throw ValidationException::withMessages([
                'product_id' => ['Owners cannot book their own rental product.'],
            ]);
        }

        if ($product->status !== ProductStatus::ACTIVE) {
            throw ValidationException::withMessages([
                'product_id' => ['This product is not currently available for booking.'],
            ]);
        }

        if ($startAt->isPast()) {
            throw ValidationException::withMessages([
                'start_at' => ['Pickup date and time must be in the future.'],
            ]);
        }

        $booking = DB::transaction(function () use ($buyer, $product, $startAt, $endAt, $quantity): Booking {
            $lockedProduct = Product::whereKey($product->id)->lockForUpdate()->firstOrFail();

            $availableQty = $this->availabilityService->availableQuantity($lockedProduct, $startAt, $endAt);
            if ($availableQty < $quantity) {
                throw ValidationException::withMessages([
                    'quantity' => ["Only {$availableQty} unit(s) available for the selected dates and times."],
                ]);
            }

            $pricing = $this->pricingService->calculate($lockedProduct, $startAt, $endAt, $quantity);

            $booking = Booking::create([
                'booking_reference' => 'RN-'.now()->format('Ymd').'-'.strtoupper(Str::random(6)),
                'product_id' => $lockedProduct->id,
                'buyer_id' => $buyer->id,
                'owner_id' => $lockedProduct->owner_id,
                'quantity' => $quantity,
                'start_at' => $startAt,
                'end_at' => $endAt,
                'billing_unit' => $pricing['billing_unit'],
                'billed_units' => $pricing['billed_units'],
                'unit_price_snapshot' => $pricing['unit_price_snapshot'],
                'rental_amount' => $pricing['rental_amount'],
                'security_deposit_amount' => $pricing['security_deposit_amount'],
                'commission_rate_snapshot' => $pricing['commission_rate_snapshot'],
                'commission_amount' => $pricing['commission_amount'],
                'owner_earning_amount' => $pricing['owner_earning_amount'],
                'late_fee_rate_snapshot' => $pricing['late_fee_rate_snapshot'],
                'total_payable' => $pricing['total_payable'],
                'status' => BookingStatus::PENDING_PAYMENT,
            ]);

            $this->recordHistory($booking, null, BookingStatus::PENDING_PAYMENT, $buyer->id, 'Booking initialized');

            ActivityLog::create([
                'user_id' => $buyer->id,
                'action' => 'booking.created',
                'subject_type' => Booking::class,
                'subject_id' => $booking->id,
                'created_at' => now(),
            ]);

            return $booking->load(['product', 'buyer', 'owner']);
        });

        $booking->buyer->notify(new BookingStatusNotification($booking, 'Booking Created', "Booking {$booking->booking_reference} created. Complete payment to confirm."));

        return $booking;
    }

    public function transition(Booking $booking, BookingStatus $target, ?User $actor = null, ?string $note = null): Booking
    {
        return DB::transaction(function () use ($booking, $target, $actor, $note): Booking {
            $locked = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();

            if (! $locked->status->canTransitionTo($target)) {
                throw ValidationException::withMessages([
                    'status' => ["Invalid state transition from {$locked->status->value} to {$target->value}."],
                ]);
            }

            $from = $locked->status;
            $locked->update(['status' => $target]);
            $this->recordHistory($locked, $from, $target, $actor?->id, $note);

            if ($target === BookingStatus::COMPLETED) {
                $this->commissions->finalizeBookingEarnings($locked);
            } elseif (in_array($target, [BookingStatus::CANCELLED, BookingStatus::REJECTED], true)) {
                $this->commissions->reversePending($locked, "Booking {$target->value}");
            }

            return $locked->fresh(['product', 'buyer', 'owner', 'statusHistories']);
        });
    }

    public function acceptByOwner(Booking $booking, User $owner): Booking
    {
        $updated = $this->transition($booking, BookingStatus::CONFIRMED, $owner, 'Owner accepted booking');
        $updated->buyer->notify(new BookingStatusNotification($updated, 'Booking Confirmed', "Your booking {$updated->booking_reference} was accepted by the owner."));

        return $updated;
    }

    public function rejectByOwner(Booking $booking, User $owner, string $reason): Booking
    {
        $updated = $this->transition($booking, BookingStatus::REJECTED, $owner, $reason);
        $updated->buyer->notify(new BookingStatusNotification($updated, 'Booking Rejected', "Your booking {$updated->booking_reference} was rejected: {$reason}"));

        return $updated;
    }

    public function markReadyForPickup(Booking $booking, User $owner): Booking
    {
        $updated = $this->transition($booking, BookingStatus::READY_FOR_PICKUP, $owner, 'Item ready for pickup');
        $updated->buyer->notify(new BookingStatusNotification($updated, 'Ready for Pickup', "Booking {$updated->booking_reference} is ready for pickup."));

        return $updated;
    }

    public function confirmHandover(Booking $booking, User $owner): Booking
    {
        return DB::transaction(function () use ($booking, $owner): Booking {
            $updated = $this->transition($booking, BookingStatus::RENTED_OUT, $owner, 'Handover confirmed to buyer');

            RentalReturn::updateOrCreate(
                ['booking_id' => $updated->id],
                [
                    'handover_confirmed_at' => now(),
                    'handover_by' => $owner->id,
                ]
            );

            $updated->buyer->notify(new BookingStatusNotification($updated, 'Rental Started', "Handover confirmed for {$updated->booking_reference}. Return by {$updated->end_at->format('d M Y H:i')}."));

            return $updated->fresh(['rentalReturn', 'product', 'buyer', 'owner']);
        });
    }

    public function confirmReturn(
        Booking $booking,
        User $owner,
        string $conditionStatus = 'good',
        ?string $damageNotes = null,
        float $damageCharge = 0
    ): Booking {
        return DB::transaction(function () use ($booking, $owner, $conditionStatus, $damageNotes, $damageCharge): Booking {
            $locked = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === BookingStatus::RENTED_OUT) {
                $locked = $this->transition($locked, BookingStatus::RETURN_PENDING, $owner, 'Buyer returned product for inspection');
            }

            $targetStatus = $conditionStatus === 'good' && $damageCharge <= 0
                ? BookingStatus::COMPLETED
                : BookingStatus::DISPUTED;

            $updated = $this->transition($locked, $targetStatus, $owner, $damageNotes ?? 'Return inspection recorded');
            $updated->update([
                'actual_return_at' => now(),
                'damage_charge_total' => round($damageCharge, 2),
            ]);

            RentalReturn::updateOrCreate(
                ['booking_id' => $updated->id],
                [
                    'return_confirmed_at' => now(),
                    'return_confirmed_by' => $owner->id,
                    'condition_status' => $conditionStatus,
                    'damage_notes' => $damageNotes,
                    'additional_damage_charge' => round($damageCharge, 2),
                ]
            );

            $updated->buyer->notify(new BookingStatusNotification(
                $updated,
                $targetStatus === BookingStatus::COMPLETED ? 'Rental Completed' : 'Return Inspection Issue',
                "Return recorded for {$updated->booking_reference} ({$conditionStatus})."
            ));

            return $updated->fresh(['rentalReturn', 'product', 'buyer', 'owner']);
        });
    }

    public function cancel(Booking $booking, User $actor, string $reason): Booking
    {
        return DB::transaction(function () use ($booking, $actor, $reason): Booking {
            $updated = $this->transition($booking, BookingStatus::CANCELLED, $actor, $reason);
            $updated->update([
                'cancellation_reason' => $reason,
                'cancelled_by' => $actor->id,
            ]);

            $updated->owner->notify(new BookingStatusNotification($updated, 'Booking Cancelled', "Booking {$updated->booking_reference} was cancelled."));

            return $updated;
        });
    }

    public function extend(Booking $booking, User $buyer, CarbonInterface $newEndAt): Booking
    {
        if ($newEndAt->lessThanOrEqualTo($booking->end_at)) {
            throw ValidationException::withMessages([
                'end_at' => ['New return date/time must be after current return date/time.'],
            ]);
        }

        if (! in_array($booking->status, [BookingStatus::CONFIRMED, BookingStatus::READY_FOR_PICKUP, BookingStatus::RENTED_OUT], true)) {
            throw ValidationException::withMessages([
                'status' => ['Booking cannot be extended in its current status.'],
            ]);
        }

        return DB::transaction(function () use ($booking, $buyer, $newEndAt): Booking {
            $lockedProduct = Product::whereKey($booking->product_id)->lockForUpdate()->firstOrFail();

            // Check additional units booked/blocked specifically in the extension slice (old end_at -> newEndAt)
            $availableInExtension = $this->availabilityService->availableQuantity($lockedProduct, $booking->end_at, $newEndAt);
            if ($availableInExtension < $booking->quantity) {
                throw ValidationException::withMessages([
                    'end_at' => ['Product is not available for the requested extension dates.'],
                ]);
            }

            $newPricing = $this->pricingService->calculate($lockedProduct, $booking->start_at, $newEndAt, $booking->quantity);

            $booking->update([
                'end_at' => $newEndAt,
                'billing_unit' => $newPricing['billing_unit'],
                'billed_units' => $newPricing['billed_units'],
                'rental_amount' => $newPricing['rental_amount'],
                'security_deposit_amount' => $newPricing['security_deposit_amount'],
                'commission_amount' => $newPricing['commission_amount'],
                'owner_earning_amount' => $newPricing['owner_earning_amount'],
                'total_payable' => round($newPricing['rental_amount'] + $newPricing['security_deposit_amount'], 2),
            ]);

            $this->recordHistory($booking, $booking->status, $booking->status, $buyer->id, "Extended return to {$newEndAt->toDateTimeString()}");

            return $booking->fresh();
        });
    }

    public function raiseDispute(Booking $booking, User $raisedBy, string $reason, string $description): Dispute
    {
        return DB::transaction(function () use ($booking, $raisedBy, $reason, $description): Dispute {
            $againstId = (int) $raisedBy->id === (int) $booking->buyer_id ? $booking->owner_id : $booking->buyer_id;

            $dispute = Dispute::create([
                'dispute_reference' => 'DSP-'.strtoupper(Str::random(8)),
                'booking_id' => $booking->id,
                'raised_by' => $raisedBy->id,
                'against_user_id' => $againstId,
                'reason' => $reason,
                'description' => $description,
                'status' => 'open',
            ]);

            if ($booking->status->canTransitionTo(BookingStatus::DISPUTED)) {
                $this->transition($booking, BookingStatus::DISPUTED, $raisedBy, "Dispute raised: {$reason}");
            }

            return $dispute;
        });
    }

    private function recordHistory(Booking $booking, ?BookingStatus $from, BookingStatus $to, ?int $actorId, ?string $note): void
    {
        BookingStatusHistory::create([
            'booking_id' => $booking->id,
            'from_status' => $from?->value,
            'to_status' => $to->value,
            'changed_by' => $actorId,
            'note' => $note,
            'created_at' => now(),
        ]);
    }
}
