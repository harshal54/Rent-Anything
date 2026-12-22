<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Commission;
use App\Models\LateReturnCharge;
use Illuminate\Support\Facades\DB;

class CommissionService
{
    public function __construct(private readonly WalletService $walletService) {}

    public function recordRentalCommission(Booking $booking): Commission
    {
        return DB::transaction(function () use ($booking): Commission {
            $existing = Commission::where('booking_id', $booking->id)
                ->where('source_type', 'rental')
                ->first();

            if ($existing) {
                return $existing;
            }

            $commission = Commission::create([
                'booking_id' => $booking->id,
                'source_type' => 'rental',
                'gross_amount' => $booking->rental_amount,
                'commission_rate' => $booking->commission_rate_snapshot,
                'commission_amount' => $booking->commission_amount,
                'owner_net_amount' => $booking->owner_earning_amount,
                'status' => 'pending',
            ]);

            $this->walletService->creditPending(
                $booking->owner_id,
                $booking,
                (float) $booking->owner_earning_amount,
                (float) $booking->commission_amount,
                "Pending rental earnings for {$booking->booking_reference}"
            );

            return $commission;
        });
    }

    public function recordLateFeeCommission(LateReturnCharge $charge): Commission
    {
        return DB::transaction(function () use ($charge): Commission {
            $commission = Commission::create([
                'booking_id' => $charge->booking_id,
                'source_type' => 'late_fee',
                'gross_amount' => $charge->calculated_amount,
                'commission_rate' => $charge->commission_rate,
                'commission_amount' => $charge->commission_amount,
                'owner_net_amount' => $charge->owner_amount,
                'status' => 'earned',
            ]);

            $booking = $charge->booking;
            $this->walletService->creditAvailableDirect(
                $booking->owner_id,
                $booking,
                (float) $charge->owner_amount,
                (float) $charge->commission_amount,
                "Late-return net earnings for {$booking->booking_reference}"
            );

            return $commission;
        });
    }

    public function finalizeBookingEarnings(Booking $booking): void
    {
        DB::transaction(function () use ($booking): void {
            $pendingCommissions = Commission::where('booking_id', $booking->id)
                ->where('source_type', 'rental')
                ->where('status', 'pending')
                ->get();

            if ($pendingCommissions->isEmpty()) {
                return;
            }

            foreach ($pendingCommissions as $comm) {
                $comm->update(['status' => 'earned']);
                $this->walletService->releasePendingToAvailable($booking, (float) $comm->owner_net_amount);
            }
        });
    }

    public function reversePending(Booking $booking, string $reason = 'Booking cancelled/rejected'): void
    {
        DB::transaction(function () use ($booking, $reason): void {
            $pendingCommissions = Commission::where('booking_id', $booking->id)
                ->where('source_type', 'rental')
                ->where('status', 'pending')
                ->get();

            foreach ($pendingCommissions as $comm) {
                $comm->update(['status' => 'reversed']);
                $this->walletService->reversePending(
                    $booking,
                    (float) $comm->owner_net_amount,
                    (float) $comm->commission_amount,
                    "{$reason}: {$booking->booking_reference}"
                );
            }
        });
    }
}
