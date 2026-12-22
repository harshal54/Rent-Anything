<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\OwnerPayout;
use App\Models\OwnerProfile;
use App\Models\OwnerWallet;
use App\Models\OwnerWalletTransaction;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\PayoutStatusNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class PayoutService
{
    public function __construct(private readonly RazorpayService $razorpay) {}

    public function requestPayout(User $owner, float $amount): OwnerPayout
    {
        $minAmount = max(1.0, (float) Setting::getValue('min_payout_amount', 10.00));
        if ($amount < $minAmount) {
            throw ValidationException::withMessages([
                'amount' => ["Minimum payout withdrawal amount is ₹{$minAmount}."],
            ]);
        }

        $profile = $owner->ownerProfile;
        $hasBank = $profile && $profile->bank_account_name && $profile->bank_ifsc && $profile->bank_account_number_enc;
        $hasUpi = $profile && ! empty($profile->upi_id);

        if (! $hasBank && ! $hasUpi) {
            throw ValidationException::withMessages([
                'payout' => ['Please configure your bank account or UPI payout details in Owner Profile first.'],
            ]);
        }

        $payout = DB::transaction(function () use ($owner, $amount, $profile): OwnerPayout {
            OwnerWallet::firstOrCreate(['owner_id' => $owner->id]);
            $wallet = OwnerWallet::where('owner_id', $owner->id)->lockForUpdate()->firstOrFail();

            if ($amount > (float) $wallet->available_balance) {
                throw ValidationException::withMessages([
                    'amount' => ["Requested amount exceeds your available balance (₹{$wallet->available_balance})."],
                ]);
            }

            $wallet->available_balance = round((float) $wallet->available_balance - $amount, 2);
            $wallet->save();

            $acct = (string) ($profile->bank_account_number_enc ?? '');
            $maskedAcct = strlen($acct) > 4 ? str_repeat('*', strlen($acct) - 4).substr($acct, -4) : $acct;

            $payout = OwnerPayout::create([
                'payout_reference' => 'POUT-'.now()->format('Ymd').'-'.strtoupper(Str::random(6)),
                'owner_id' => $owner->id,
                'wallet_id' => $wallet->id,
                'amount' => round($amount, 2),
                'bank_snapshot_json' => [
                    'account_name' => $profile->bank_account_name,
                    'account_number_masked' => $maskedAcct,
                    'ifsc' => $profile->bank_ifsc,
                    'upi_id' => $profile->upi_id,
                ],
                'payout_mode' => 'manual',
                'status' => 'requested',
            ]);

            OwnerWalletTransaction::create([
                'wallet_id' => $wallet->id,
                'payout_id' => $payout->id,
                'type' => 'debit_payout',
                'amount' => -$amount,
                'balance_after' => $wallet->available_balance,
                'description' => "Payout requested ({$payout->payout_reference})",
                'created_at' => now(),
            ]);

            ActivityLog::create([
                'user_id' => $owner->id,
                'action' => 'owner.payout_requested',
                'subject_type' => OwnerPayout::class,
                'subject_id' => $payout->id,
                'created_at' => now(),
            ]);

            return $payout;
        });

        $autoPayout = (bool) Setting::getValue('auto_payout_enabled', false);
        if ($autoPayout && $this->razorpay->hasRazorpayXConfigured()) {
            try {
                return $this->dispatchRazorpayXPayout($payout, null);
            } catch (Throwable $e) {
                $this->failAndRestore($payout, 'Auto-payout failed: '.$e->getMessage());

                throw ValidationException::withMessages([
                    'payout' => ['Instant RazorpayX transfer failed: '.$e->getMessage()],
                ]);
            }
        }

        return $payout;
    }

    public function approveAndProcess(OwnerPayout $payout, User $admin, ?string $gatewayPayoutId = null): OwnerPayout
    {
        if ($gatewayPayoutId === null && $this->razorpay->hasRazorpayXConfigured()) {
            return $this->dispatchRazorpayXPayout($payout, $admin);
        }

        return DB::transaction(function () use ($payout, $admin, $gatewayPayoutId): OwnerPayout {
            $locked = OwnerPayout::whereKey($payout->id)->lockForUpdate()->firstOrFail();
            if (! in_array($locked->status, ['requested', 'approved', 'processing'], true)) {
                throw ValidationException::withMessages(['status' => ['Payout cannot be processed in its current state.']]);
            }

            $wallet = OwnerWallet::whereKey($locked->wallet_id)->lockForUpdate()->firstOrFail();
            $wallet->withdrawn_balance = round((float) $wallet->withdrawn_balance + (float) $locked->amount, 2);
            $wallet->save();

            $locked->update([
                'status' => 'processed',
                'payout_mode' => 'manual',
                'razorpay_payout_id' => $gatewayPayoutId ?: ('rzp_pout_'.strtoupper(Str::random(10))),
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
                'processed_at' => now(),
            ]);

            ActivityLog::create([
                'user_id' => $admin->id,
                'action' => 'admin.payout_processed',
                'subject_type' => OwnerPayout::class,
                'subject_id' => $locked->id,
                'created_at' => now(),
            ]);

            $locked->owner->notify(new PayoutStatusNotification($locked->fresh()));

            return $locked->fresh();
        });
    }

    public function dispatchRazorpayXPayout(OwnerPayout $payout, ?User $admin = null): OwnerPayout
    {
        $owner = $payout->owner;
        /** @var OwnerProfile $profile */
        $profile = OwnerProfile::firstOrCreate(['user_id' => $owner->id]);

        $contactId = $profile->razorpay_contact_id;
        if (! $contactId) {
            $contactId = $this->razorpay->createContact($owner);
            $profile->update(['razorpay_contact_id' => $contactId]);
        }

        $fundAccountId = $profile->razorpay_fund_account_id;
        if (! $fundAccountId) {
            $fundAccountId = $this->razorpay->createFundAccount($contactId, $profile->fresh());
            $profile->update(['razorpay_fund_account_id' => $fundAccountId]);
        }

        $hasBank = $profile->bank_account_name && $profile->bank_ifsc && $profile->bank_account_number_enc;
        $mode = $hasBank
            ? (string) Setting::getValue('razorpayx_payout_mode', 'IMPS')
            : 'UPI';

        $gwResp = $this->razorpay->createPayout(
            $fundAccountId,
            (float) $payout->amount,
            $payout->payout_reference,
            $mode,
            (string) Setting::getValue('currency', 'INR'),
            "Payout {$payout->payout_reference}"
        );

        $gwStatus = strtolower((string) ($gwResp['status'] ?? 'processing'));
        $isProcessed = $gwStatus === 'processed';

        return DB::transaction(function () use ($payout, $admin, $gwResp, $isProcessed): OwnerPayout {
            $locked = OwnerPayout::whereKey($payout->id)->lockForUpdate()->firstOrFail();
            if (! in_array($locked->status, ['requested', 'approved', 'processing'], true)) {
                return $locked;
            }

            if ($isProcessed) {
                $wallet = OwnerWallet::whereKey($locked->wallet_id)->lockForUpdate()->firstOrFail();
                $wallet->withdrawn_balance = round((float) $wallet->withdrawn_balance + (float) $locked->amount, 2);
                $wallet->save();
            }

            $locked->update([
                'status' => $isProcessed ? 'processed' : 'processing',
                'payout_mode' => 'razorpayx',
                'razorpay_payout_id' => (string) ($gwResp['id'] ?? $locked->razorpay_payout_id),
                'gateway_response_json' => $gwResp,
                'reviewed_by' => $admin?->id ?? $locked->reviewed_by,
                'reviewed_at' => $admin ? now() : $locked->reviewed_at,
                'processed_at' => $isProcessed ? now() : null,
            ]);

            ActivityLog::create([
                'user_id' => $admin?->id ?? $locked->owner_id,
                'action' => $isProcessed ? 'payout.razorpayx_processed' : 'payout.razorpayx_queued',
                'subject_type' => OwnerPayout::class,
                'subject_id' => $locked->id,
                'created_at' => now(),
            ]);

            if ($isProcessed) {
                $locked->owner->notify(new PayoutStatusNotification($locked->fresh()));
            }

            return $locked->fresh();
        });
    }

    /**
     * @param  array<string, mixed>  $entity
     */
    public function handleGatewayWebhook(string $event, string $rpPayoutId, string $referenceId, array $entity): void
    {
        $payout = OwnerPayout::when($rpPayoutId !== '', fn ($q) => $q->where('razorpay_payout_id', $rpPayoutId))
            ->when($rpPayoutId === '' && $referenceId !== '', fn ($q) => $q->where('payout_reference', $referenceId))
            ->first();

        if (! $payout && $referenceId !== '') {
            $payout = OwnerPayout::where('payout_reference', $referenceId)->first();
        }

        if (! $payout) {
            return;
        }

        if ($event === 'payout.processed') {
            DB::transaction(function () use ($payout, $rpPayoutId, $entity): void {
                $locked = OwnerPayout::whereKey($payout->id)->lockForUpdate()->firstOrFail();
                if ($locked->status === 'processed') {
                    return;
                }

                $wallet = OwnerWallet::whereKey($locked->wallet_id)->lockForUpdate()->firstOrFail();
                $wallet->withdrawn_balance = round((float) $wallet->withdrawn_balance + (float) $locked->amount, 2);
                $wallet->save();

                $locked->update([
                    'status' => 'processed',
                    'razorpay_payout_id' => $rpPayoutId ?: $locked->razorpay_payout_id,
                    'gateway_response_json' => $entity,
                    'processed_at' => now(),
                ]);

                $locked->owner->notify(new PayoutStatusNotification($locked->fresh()));
            });
        } elseif (in_array($event, ['payout.reversed', 'payout.failed', 'payout.rejected'], true)) {
            $reason = (string) ($entity['failure_reason'] ?? $entity['status_details']['description'] ?? "Gateway {$event}");
            $this->failAndRestore($payout, $reason, $entity);
        }
    }

    /**
     * @param  array<string, mixed>|null  $entity
     */
    public function failAndRestore(OwnerPayout $payout, string $reason, ?array $entity = null): OwnerPayout
    {
        return DB::transaction(function () use ($payout, $reason, $entity): OwnerPayout {
            $locked = OwnerPayout::whereKey($payout->id)->lockForUpdate()->firstOrFail();
            if (in_array($locked->status, ['rejected', 'failed'], true)) {
                return $locked;
            }

            $wallet = OwnerWallet::whereKey($locked->wallet_id)->lockForUpdate()->firstOrFail();
            $wallet->available_balance = round((float) $wallet->available_balance + (float) $locked->amount, 2);
            if ($locked->status === 'processed') {
                $wallet->withdrawn_balance = max(0, round((float) $wallet->withdrawn_balance - (float) $locked->amount, 2));
            }
            $wallet->save();

            $locked->update([
                'status' => 'failed',
                'failure_reason' => $reason,
                'gateway_response_json' => $entity ?? $locked->gateway_response_json,
            ]);

            OwnerWalletTransaction::create([
                'wallet_id' => $wallet->id,
                'payout_id' => $locked->id,
                'type' => 'reversal',
                'amount' => (float) $locked->amount,
                'balance_after' => $wallet->available_balance,
                'description' => "Payout failed/reversed & restored ({$locked->payout_reference})",
                'created_at' => now(),
            ]);

            $locked->owner->notify(new PayoutStatusNotification($locked->fresh()));

            return $locked->fresh();
        });
    }

    public function reject(OwnerPayout $payout, User $admin, string $reason): OwnerPayout
    {
        return DB::transaction(function () use ($payout, $admin, $reason): OwnerPayout {
            $locked = OwnerPayout::whereKey($payout->id)->lockForUpdate()->firstOrFail();
            if (! in_array($locked->status, ['requested', 'approved'], true)) {
                throw ValidationException::withMessages(['status' => ['Only pending payouts can be rejected.']]);
            }

            $wallet = OwnerWallet::whereKey($locked->wallet_id)->lockForUpdate()->firstOrFail();
            $wallet->available_balance = round((float) $wallet->available_balance + (float) $locked->amount, 2);
            $wallet->save();

            $locked->update([
                'status' => 'rejected',
                'rejection_reason' => $reason,
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
            ]);

            OwnerWalletTransaction::create([
                'wallet_id' => $wallet->id,
                'payout_id' => $locked->id,
                'type' => 'reversal',
                'amount' => (float) $locked->amount,
                'balance_after' => $wallet->available_balance,
                'description' => "Payout rejected & restored ({$locked->payout_reference})",
                'created_at' => now(),
            ]);

            $locked->owner->notify(new PayoutStatusNotification($locked->fresh()));

            return $locked->fresh();
        });
    }
}
