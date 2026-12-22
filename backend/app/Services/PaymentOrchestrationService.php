<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\LateReturnCharge;
use App\Models\OwnerOnboardingPayment;
use App\Models\OwnerProfile;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\SecurityDeposit;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\BookingStatusNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PaymentOrchestrationService
{
    public function __construct(
        private readonly RazorpayService $razorpay,
        private readonly AvailabilityService $availability,
        private readonly BookingService $bookingService,
        private readonly OwnerOnboardingService $onboardingService,
        private readonly CommissionService $commissions,
        private readonly PayoutService $payoutService,
    ) {}

    public function createOwnerOnboardingOrder(User $owner, string $idempotencyKey): OwnerOnboardingPayment
    {
        $profile = OwnerProfile::firstOrCreate(['user_id' => $owner->id]);
        if ($profile->onboarding_fee_paid) {
            throw ValidationException::withMessages([
                'payment' => ['Owner registration fee has already been paid for this account.'],
            ]);
        }

        $existing = OwnerOnboardingPayment::where('idempotency_key', $idempotencyKey)->first();
        if ($existing) {
            return $existing;
        }

        $fee = (float) Setting::getValue('owner_registration_fee', 999.00);
        $currency = (string) Setting::getValue('currency', 'INR');
        $receipt = 'ONB-'.$owner->id.'-'.strtoupper(Str::random(6));

        $order = $this->razorpay->createOrder($fee, $receipt, [
            'payment_type' => PaymentType::OWNER_REGISTRATION->value,
            'user_id' => $owner->id,
        ], $currency);

        return OwnerOnboardingPayment::create([
            'user_id' => $owner->id,
            'razorpay_order_id' => $order['id'],
            'amount' => $fee,
            'currency' => $currency,
            'status' => 'created',
            'idempotency_key' => $idempotencyKey,
        ]);
    }

    public function createBookingOrder(User $buyer, Booking $booking, string $idempotencyKey): Payment
    {
        if ((int) $booking->buyer_id !== (int) $buyer->id) {
            throw ValidationException::withMessages(['booking' => ['Unauthorized booking payment attempt.']]);
        }

        if ($booking->status !== BookingStatus::PENDING_PAYMENT) {
            throw ValidationException::withMessages(['booking' => ['Booking is not awaiting payment.']]);
        }

        $existing = Payment::where('idempotency_key', $idempotencyKey)->first();
        if ($existing) {
            return $existing;
        }

        if (Payment::where('booking_id', $booking->id)->where('payment_type', PaymentType::RENTAL_BOOKING->value)->where('status', PaymentStatus::CAPTURED->value)->exists()) {
            throw ValidationException::withMessages(['booking' => ['Rental payment has already been captured for this booking.']]);
        }

        $available = $this->availability->availableQuantity($booking->product, $booking->start_at, $booking->end_at);
        if ($available < $booking->quantity) {
            throw ValidationException::withMessages(['booking' => ['Product is no longer available for the selected dates.']]);
        }

        $currency = (string) Setting::getValue('currency', 'INR');
        $reference = 'PAY-'.strtoupper(Str::random(10));
        $order = $this->razorpay->createOrder((float) $booking->total_payable, $reference, [
            'payment_type' => PaymentType::RENTAL_BOOKING->value,
            'booking_id' => $booking->id,
            'booking_reference' => $booking->booking_reference,
        ], $currency);

        return Payment::create([
            'payment_reference' => $reference,
            'user_id' => $buyer->id,
            'booking_id' => $booking->id,
            'payment_type' => PaymentType::RENTAL_BOOKING,
            'razorpay_order_id' => $order['id'],
            'amount' => $booking->total_payable,
            'rental_component' => $booking->rental_amount,
            'deposit_component' => $booking->security_deposit_amount,
            'currency' => $currency,
            'status' => PaymentStatus::CREATED,
            'idempotency_key' => $idempotencyKey,
        ]);
    }

    public function createLateFeeOrder(User $buyer, LateReturnCharge $charge, string $idempotencyKey): Payment
    {
        if (in_array($charge->status, ['paid', 'waived'], true)) {
            throw ValidationException::withMessages(['charge' => ['This late charge is already settled.']]);
        }

        $existing = Payment::where('idempotency_key', $idempotencyKey)->first();
        if ($existing) {
            return $existing;
        }

        $currency = (string) Setting::getValue('currency', 'INR');
        $reference = 'LPAY-'.strtoupper(Str::random(10));
        $order = $this->razorpay->createOrder((float) $charge->calculated_amount, $reference, [
            'payment_type' => PaymentType::LATE_FEE->value,
            'booking_id' => $charge->booking_id,
            'late_charge_id' => $charge->id,
        ], $currency);

        $payment = Payment::create([
            'payment_reference' => $reference,
            'user_id' => $buyer->id,
            'booking_id' => $charge->booking_id,
            'payment_type' => PaymentType::LATE_FEE,
            'razorpay_order_id' => $order['id'],
            'amount' => $charge->calculated_amount,
            'rental_component' => $charge->calculated_amount,
            'deposit_component' => 0,
            'currency' => $currency,
            'status' => PaymentStatus::CREATED,
            'idempotency_key' => $idempotencyKey,
        ]);

        $charge->update(['payment_id' => $payment->id]);

        return $payment;
    }

    public function verifyAndCapture(string $orderId, string $paymentId, string $signature): Payment|OwnerOnboardingPayment
    {
        if (! $this->razorpay->verifyPaymentSignature($orderId, $paymentId, $signature)) {
            throw ValidationException::withMessages(['signature' => ['Invalid Razorpay payment signature.']]);
        }

        if ($onboarding = OwnerOnboardingPayment::where('razorpay_order_id', $orderId)->first()) {
            return $this->captureOnboarding($onboarding, $paymentId, $signature);
        }

        $payment = Payment::where('razorpay_order_id', $orderId)->firstOrFail();

        return $this->capturePayment($payment, $paymentId, $signature);
    }

    public function handleWebhook(string $rawPayload, string $signature): void
    {
        if (! $this->razorpay->verifyWebhookSignature($rawPayload, $signature)) {
            throw ValidationException::withMessages(['webhook' => ['Invalid Razorpay webhook signature.']]);
        }

        $payload = json_decode($rawPayload, true) ?? [];
        $event = (string) ($payload['event'] ?? '');
        $entity = $payload['payload']['payment']['entity'] ?? [];
        $orderId = (string) ($entity['order_id'] ?? '');
        $paymentId = (string) ($entity['id'] ?? '');

        if ($event === 'payment.captured' && $orderId !== '' && $paymentId !== '') {
            if ($onboarding = OwnerOnboardingPayment::where('razorpay_order_id', $orderId)->first()) {
                $this->captureOnboarding($onboarding, $paymentId, null, $payload);

                return;
            }
            if ($payment = Payment::where('razorpay_order_id', $orderId)->first()) {
                $this->capturePayment($payment, $paymentId, null, $payload);
            }
        } elseif ($event === 'payment.failed' && $orderId !== '') {
            $reason = (string) ($entity['error_description'] ?? 'Payment failed');
            OwnerOnboardingPayment::where('razorpay_order_id', $orderId)
                ->where('status', '!=', 'paid')
                ->update(['status' => 'failed', 'failure_reason' => $reason]);
            Payment::where('razorpay_order_id', $orderId)
                ->where('status', '!=', PaymentStatus::CAPTURED->value)
                ->update(['status' => PaymentStatus::FAILED, 'gateway_payload_json' => $payload]);
        } elseif ($event === 'refund.processed') {
            $refundEntity = $payload['payload']['refund']['entity'] ?? [];
            $refundId = (string) ($refundEntity['id'] ?? '');
            if ($refundId !== '') {
                Refund::where('razorpay_refund_id', $refundId)->update([
                    'status' => 'processed',
                    'processed_at' => now(),
                ]);
            }
        } elseif (in_array($event, ['payout.processed', 'payout.reversed', 'payout.failed', 'payout.rejected'], true)) {
            $payoutEntity = $payload['payload']['payout']['entity'] ?? [];
            $rpPayoutId = (string) ($payoutEntity['id'] ?? '');
            $referenceId = (string) ($payoutEntity['reference_id'] ?? '');
            if ($rpPayoutId !== '' || $referenceId !== '') {
                $this->payoutService->handleGatewayWebhook($event, $rpPayoutId, $referenceId, $payoutEntity);
            }
        }
    }

    public function processRefund(
        Payment $payment,
        float $amount,
        string $refundType,
        string $reason,
        ?User $actor = null
    ): Refund {
        if (! $payment->razorpay_payment_id) {
            throw ValidationException::withMessages(['payment' => ['Cannot refund an uncaptured payment.']]);
        }

        if ($amount <= 0 || $amount > (float) $payment->amount) {
            throw ValidationException::withMessages(['amount' => ['Invalid refund amount.']]);
        }

        return DB::transaction(function () use ($payment, $amount, $refundType, $reason, $actor): Refund {
            $gwRefund = $this->razorpay->refundPayment($payment->razorpay_payment_id, $amount, [
                'booking_id' => $payment->booking_id,
                'refund_type' => $refundType,
            ]);

            $refund = Refund::create([
                'payment_id' => $payment->id,
                'booking_id' => $payment->booking_id,
                'razorpay_refund_id' => $gwRefund['id'] ?? ('rfnd_'.Str::random(10)),
                'refund_type' => $refundType,
                'amount' => $amount,
                'reason' => $reason,
                'status' => 'processed',
                'processed_by' => $actor?->id,
                'processed_at' => now(),
            ]);

            $totalRefunded = (float) $payment->refunds()->where('status', 'processed')->sum('amount');
            $payment->update([
                'status' => $totalRefunded >= (float) $payment->amount
                    ? PaymentStatus::REFUNDED
                    : PaymentStatus::PARTIALLY_REFUNDED,
            ]);

            if ($refundType === 'deposit_release' && $payment->booking?->securityDeposit) {
                $deposit = $payment->booking->securityDeposit;
                $deducted = max(0, (float) $deposit->held_amount - $amount);
                $deposit->update([
                    'deducted_amount' => $deducted,
                    'refunded_amount' => $amount,
                    'status' => $deducted > 0 ? 'partially_deducted' : 'refunded',
                    'settled_at' => now(),
                ]);
            }

            return $refund;
        });
    }

    private function captureOnboarding(
        OwnerOnboardingPayment $onboarding,
        string $paymentId,
        ?string $signature = null,
        ?array $payload = null
    ): OwnerOnboardingPayment {
        return DB::transaction(function () use ($onboarding, $paymentId, $signature): OwnerOnboardingPayment {
            $locked = OwnerOnboardingPayment::whereKey($onboarding->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === 'paid') {
                return $locked;
            }

            $locked->update([
                'razorpay_payment_id' => $paymentId,
                'razorpay_signature' => $signature ?? $locked->razorpay_signature,
                'status' => 'paid',
                'paid_at' => now(),
            ]);

            $profile = OwnerProfile::firstOrCreate(['user_id' => $locked->user_id]);
            $this->onboardingService->markOnboardingFeePaid($profile);

            ActivityLog::create([
                'user_id' => $locked->user_id,
                'action' => 'owner.onboarding_payment_captured',
                'subject_type' => OwnerOnboardingPayment::class,
                'subject_id' => $locked->id,
                'created_at' => now(),
            ]);

            return $locked->fresh();
        });
    }

    /**
     * @param  array<string, mixed>|null  $payload
     */
    private function capturePayment(
        Payment $payment,
        string $paymentId,
        ?string $signature = null,
        ?array $payload = null
    ): Payment {
        return DB::transaction(function () use ($payment, $paymentId, $signature, $payload): Payment {
            $locked = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === PaymentStatus::CAPTURED) {
                return $locked;
            }

            $locked->update([
                'razorpay_payment_id' => $paymentId,
                'razorpay_signature' => $signature ?? $locked->razorpay_signature,
                'status' => PaymentStatus::CAPTURED,
                'gateway_payload_json' => $payload ?? $locked->gateway_payload_json,
                'verified_at' => now(),
            ]);

            if ($locked->payment_type === PaymentType::RENTAL_BOOKING && $locked->booking) {
                $booking = $locked->booking;
                if ($booking->status === BookingStatus::PENDING_PAYMENT) {
                    $this->bookingService->transition($booking, BookingStatus::PAYMENT_COMPLETED, $locked->user, 'Razorpay payment captured');
                    $this->bookingService->transition($booking, BookingStatus::PENDING_OWNER_APPROVAL, $locked->user, 'Awaiting owner confirmation');
                }

                if ((float) $locked->deposit_component > 0) {
                    SecurityDeposit::firstOrCreate(
                        ['booking_id' => $booking->id],
                        [
                            'payment_id' => $locked->id,
                            'held_amount' => $locked->deposit_component,
                            'status' => 'held',
                        ]
                    );
                }

                $this->commissions->recordRentalCommission($booking);

                $booking->owner->notify(new BookingStatusNotification($booking, 'New Paid Booking Request', "Booking {$booking->booking_reference} was paid and awaits your approval."));
            } elseif ($locked->payment_type === PaymentType::LATE_FEE) {
                $charges = LateReturnCharge::where('payment_id', $locked->id)->get();
                foreach ($charges as $charge) {
                    $charge->update(['status' => 'paid']);
                    $this->commissions->recordLateFeeCommission($charge);
                }
            }

            return $locked->fresh();
        });
    }
}
