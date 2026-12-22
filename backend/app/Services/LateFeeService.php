<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\LateReturnCharge;
use App\Models\Setting;
use App\Notifications\BookingStatusNotification;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class LateFeeService
{
    public function __construct(private readonly BookingService $bookingService) {}

    /**
     * Scan active rentals past scheduled return + grace period, mark overdue, and calculate late fees.
     */
    public function processOverdueBookings(?CarbonInterface $asOf = null): int
    {
        $now = $asOf ?? now();
        $graceMinutes = (int) Setting::getValue('late_fee_grace_minutes', 60);
        $cutoff = $now->copy()->subMinutes($graceMinutes);

        $overdueBookings = Booking::with(['product', 'buyer', 'owner'])
            ->whereIn('status', [
                BookingStatus::RENTED_OUT->value,
                BookingStatus::RETURN_PENDING->value,
                BookingStatus::OVERDUE->value,
            ])
            ->where('end_at', '<', $cutoff)
            ->get();

        $processed = 0;

        foreach ($overdueBookings as $booking) {
            $this->assessLateCharge($booking, $now);
            $processed++;
        }

        return $processed;
    }

    public function assessLateCharge(Booking $booking, ?CarbonInterface $asOf = null): ?LateReturnCharge
    {
        $now = $asOf ?? now();
        $graceMinutes = (int) Setting::getValue('late_fee_grace_minutes', 60);

        if ($now->lessThanOrEqualTo($booking->end_at->copy()->addMinutes($graceMinutes))) {
            return null;
        }

        $mode = (string) Setting::getValue('late_fee_calculation_mode', 'per_24_hours');
        $maxMultiplier = (float) Setting::getValue('max_late_charge_multiplier', 3.00);
        $lateCommissionRate = (float) Setting::getValue('late_fee_commission_rate', 10.00);

        $overdueMinutes = (int) $booking->end_at->diffInMinutes($now);
        $overdueHours = max(1, (int) ceil($overdueMinutes / 60));

        if ($mode === 'per_calendar_day') {
            $billableDays = max(1, (int) $booking->end_at->copy()->startOfDay()->diffInDays($now->copy()->startOfDay()));
        } else {
            $billableDays = max(1, (int) ceil($overdueHours / 24));
        }

        $ratePerDay = (float) $booking->late_fee_rate_snapshot;
        $rawAmount = round($ratePerDay * $billableDays * $booking->quantity, 2);

        if ($maxMultiplier > 0) {
            $cap = round((float) $booking->rental_amount * $maxMultiplier, 2);
            $rawAmount = min($rawAmount, $cap);
        }

        $commissionAmount = round($rawAmount * ($lateCommissionRate / 100), 2);
        $ownerAmount = round($rawAmount - $commissionAmount, 2);

        return DB::transaction(function () use ($booking, $now, $overdueHours, $billableDays, $ratePerDay, $rawAmount, $lateCommissionRate, $commissionAmount, $ownerAmount): LateReturnCharge {
            if (in_array($booking->status, [BookingStatus::RENTED_OUT, BookingStatus::RETURN_PENDING], true)) {
                $booking = $this->bookingService->transition($booking, BookingStatus::OVERDUE, null, 'Rental overdue past grace period');
            }

            $charge = LateReturnCharge::where('booking_id', $booking->id)
                ->whereIn('status', ['pending', 'invoiced'])
                ->first();

            $previousDays = $charge?->billable_late_days ?? 0;

            if ($charge) {
                $charge->update([
                    'calculated_at' => $now,
                    'overdue_hours' => $overdueHours,
                    'billable_late_days' => $billableDays,
                    'rate_per_day' => $ratePerDay,
                    'calculated_amount' => $rawAmount,
                    'commission_rate' => $lateCommissionRate,
                    'commission_amount' => $commissionAmount,
                    'owner_amount' => $ownerAmount,
                    'status' => 'invoiced',
                ]);
            } else {
                $charge = LateReturnCharge::create([
                    'booking_id' => $booking->id,
                    'scheduled_return_at' => $booking->end_at,
                    'calculated_at' => $now,
                    'overdue_hours' => $overdueHours,
                    'billable_late_days' => $billableDays,
                    'rate_per_day' => $ratePerDay,
                    'calculated_amount' => $rawAmount,
                    'commission_rate' => $lateCommissionRate,
                    'commission_amount' => $commissionAmount,
                    'owner_amount' => $ownerAmount,
                    'status' => 'invoiced',
                ]);
            }

            $totalLate = (float) LateReturnCharge::where('booking_id', $booking->id)
                ->where('status', '!=', 'waived')
                ->sum('calculated_amount');
            $booking->update(['late_fee_total' => $totalLate]);

            if ($billableDays > $previousDays) {
                $booking->buyer->notify(new BookingStatusNotification(
                    $booking,
                    'Rental Overdue - Late Fee Generated',
                    "Booking {$booking->booking_reference} is overdue by {$billableDays} day(s). Late fee: ₹{$rawAmount}."
                ));
                $booking->owner->notify(new BookingStatusNotification(
                    $booking,
                    'Customer Rental Overdue',
                    "Booking {$booking->booking_reference} is overdue by {$billableDays} day(s)."
                ));
            }

            return $charge->fresh();
        });
    }

    public function waive(LateReturnCharge $charge): LateReturnCharge
    {
        return DB::transaction(function () use ($charge): LateReturnCharge {
            $charge->update(['status' => 'waived']);
            $remaining = (float) LateReturnCharge::where('booking_id', $charge->booking_id)
                ->where('status', '!=', 'waived')
                ->sum('calculated_amount');
            $charge->booking->update(['late_fee_total' => $remaining]);

            return $charge->fresh();
        });
    }

    public function sendUpcomingReminders(?CarbonInterface $asOf = null): int
    {
        $now = $asOf ?? now();
        $sent = 0;

        // Upcoming pickup reminders (next 2 hours)
        $startingSoon = Booking::with(['product', 'buyer'])
            ->whereIn('status', [BookingStatus::CONFIRMED->value, BookingStatus::READY_FOR_PICKUP->value])
            ->whereBetween('start_at', [$now, $now->copy()->addHours(2)])
            ->get();

        foreach ($startingSoon as $booking) {
            $alreadySent = ActivityLog::where('action', 'reminder.rental_starting')
                ->where('subject_type', Booking::class)
                ->where('subject_id', $booking->id)
                ->exists();

            if (! $alreadySent) {
                $booking->buyer->notify(new BookingStatusNotification(
                    $booking,
                    'Rental Starting Soon',
                    "Reminder: Pickup for {$booking->booking_reference} starts at {$booking->start_at->format('d M Y H:i')}."
                ));
                ActivityLog::create([
                    'action' => 'reminder.rental_starting',
                    'subject_type' => Booking::class,
                    'subject_id' => $booking->id,
                    'created_at' => $now,
                ]);
                $sent++;
            }
        }

        // Upcoming return reminders (next 2 hours)
        $returningSoon = Booking::with(['product', 'buyer'])
            ->where('status', BookingStatus::RENTED_OUT->value)
            ->whereBetween('end_at', [$now, $now->copy()->addHours(2)])
            ->get();

        foreach ($returningSoon as $booking) {
            $alreadySent = ActivityLog::where('action', 'reminder.return_deadline')
                ->where('subject_type', Booking::class)
                ->where('subject_id', $booking->id)
                ->exists();

            if (! $alreadySent) {
                $booking->buyer->notify(new BookingStatusNotification(
                    $booking,
                    'Return Deadline Reminder',
                    "Reminder: Please return {$booking->booking_reference} by {$booking->end_at->format('d M Y H:i')} to avoid late fees."
                ));
                ActivityLog::create([
                    'action' => 'reminder.return_deadline',
                    'subject_type' => Booking::class,
                    'subject_id' => $booking->id,
                    'created_at' => $now,
                ]);
                $sent++;
            }
        }

        return $sent;
    }
}
