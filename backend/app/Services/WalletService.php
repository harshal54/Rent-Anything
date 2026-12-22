<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\OwnerWallet;
use App\Models\OwnerWalletTransaction;
use Illuminate\Support\Facades\DB;

class WalletService
{
    public function creditPending(int $ownerId, Booking $booking, float $netAmount, float $commissionAmount, string $description): void
    {
        if ($netAmount <= 0) {
            return;
        }

        DB::transaction(function () use ($ownerId, $booking, $netAmount, $commissionAmount, $description): void {
            $wallet = $this->lockOrCreateWallet($ownerId);

            // Idempotency guard per booking + credit_pending
            $alreadyCredited = OwnerWalletTransaction::where('wallet_id', $wallet->id)
                ->where('booking_id', $booking->id)
                ->where('type', 'credit_pending')
                ->exists();

            if ($alreadyCredited) {
                return;
            }

            $wallet->pending_balance = round((float) $wallet->pending_balance + $netAmount, 2);
            $wallet->total_commission_deducted = round((float) $wallet->total_commission_deducted + $commissionAmount, 2);
            $wallet->save();

            OwnerWalletTransaction::create([
                'wallet_id' => $wallet->id,
                'booking_id' => $booking->id,
                'type' => 'credit_pending',
                'amount' => $netAmount,
                'balance_after' => $wallet->pending_balance,
                'description' => $description,
                'created_at' => now(),
            ]);
        });
    }

    public function releasePendingToAvailable(Booking $booking, float $amount): void
    {
        if ($amount <= 0) {
            return;
        }

        DB::transaction(function () use ($booking, $amount): void {
            $wallet = $this->lockOrCreateWallet($booking->owner_id);

            $alreadyReleased = OwnerWalletTransaction::where('wallet_id', $wallet->id)
                ->where('booking_id', $booking->id)
                ->where('type', 'release_available')
                ->where('description', 'like', 'Rental earnings released%')
                ->exists();

            if ($alreadyReleased) {
                return;
            }

            $releaseAmt = min($amount, (float) $wallet->pending_balance);
            $wallet->pending_balance = round((float) $wallet->pending_balance - $releaseAmt, 2);
            $wallet->available_balance = round((float) $wallet->available_balance + $amount, 2);
            $wallet->total_earned = round((float) $wallet->total_earned + $amount, 2);
            $wallet->save();

            OwnerWalletTransaction::create([
                'wallet_id' => $wallet->id,
                'booking_id' => $booking->id,
                'type' => 'release_available',
                'amount' => $amount,
                'balance_after' => $wallet->available_balance,
                'description' => "Rental earnings released for {$booking->booking_reference}",
                'created_at' => now(),
            ]);
        });
    }

    public function creditAvailableDirect(int $ownerId, Booking $booking, float $netAmount, float $commissionAmount, string $description): void
    {
        if ($netAmount <= 0) {
            return;
        }

        DB::transaction(function () use ($ownerId, $booking, $netAmount, $commissionAmount, $description): void {
            $wallet = $this->lockOrCreateWallet($ownerId);

            $wallet->available_balance = round((float) $wallet->available_balance + $netAmount, 2);
            $wallet->total_earned = round((float) $wallet->total_earned + $netAmount, 2);
            $wallet->total_commission_deducted = round((float) $wallet->total_commission_deducted + $commissionAmount, 2);
            $wallet->save();

            OwnerWalletTransaction::create([
                'wallet_id' => $wallet->id,
                'booking_id' => $booking->id,
                'type' => 'release_available',
                'amount' => $netAmount,
                'balance_after' => $wallet->available_balance,
                'description' => $description,
                'created_at' => now(),
            ]);
        });
    }

    public function reversePending(Booking $booking, float $netAmount, float $commissionAmount, string $description): void
    {
        if ($netAmount <= 0) {
            return;
        }

        DB::transaction(function () use ($booking, $netAmount, $commissionAmount, $description): void {
            $wallet = $this->lockOrCreateWallet($booking->owner_id);

            $hasCredit = OwnerWalletTransaction::where('wallet_id', $wallet->id)
                ->where('booking_id', $booking->id)
                ->where('type', 'credit_pending')
                ->exists();

            $alreadyReversed = OwnerWalletTransaction::where('wallet_id', $wallet->id)
                ->where('booking_id', $booking->id)
                ->where('type', 'reversal')
                ->exists();

            if (! $hasCredit || $alreadyReversed) {
                return;
            }

            $reverseAmt = min($netAmount, (float) $wallet->pending_balance);
            $wallet->pending_balance = round((float) $wallet->pending_balance - $reverseAmt, 2);
            $wallet->total_commission_deducted = max(0, round((float) $wallet->total_commission_deducted - $commissionAmount, 2));
            $wallet->save();

            OwnerWalletTransaction::create([
                'wallet_id' => $wallet->id,
                'booking_id' => $booking->id,
                'type' => 'reversal',
                'amount' => -$reverseAmt,
                'balance_after' => $wallet->pending_balance,
                'description' => $description,
                'created_at' => now(),
            ]);
        });
    }

    private function lockOrCreateWallet(int $ownerId): OwnerWallet
    {
        OwnerWallet::firstOrCreate(['owner_id' => $ownerId]);

        return OwnerWallet::where('owner_id', $ownerId)->lockForUpdate()->firstOrFail();
    }
}
