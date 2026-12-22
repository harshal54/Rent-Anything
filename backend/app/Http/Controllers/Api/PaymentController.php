<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\LateReturnCharge;
use App\Models\OwnerOnboardingPayment;
use App\Models\Payment;
use App\Services\PaymentOrchestrationService;
use App\Services\RazorpayService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

class PaymentController extends Controller
{
    public function __construct(
        private readonly PaymentOrchestrationService $orchestration,
        private readonly RazorpayService $razorpay,
    ) {}

    public function ownerOnboardingOrder(Request $request): JsonResponse
    {
        $key = $request->string('idempotency_key')->toString() ?: ('mob-onb-'.$request->user()->id.'-'.Str::uuid());
        $payment = $this->orchestration->createOwnerOnboardingOrder($request->user(), $key);

        return response()->json([
            'key_id' => $this->razorpay->keyId(),
            'order_id' => $payment->razorpay_order_id,
            'amount' => $payment->amount,
            'currency' => $payment->currency,
            'checkout_url' => URL::temporarySignedRoute('payments.mobile.checkout', now()->addMinutes(30), ['orderId' => $payment->razorpay_order_id]),
        ]);
    }

    public function bookingOrder(Request $request, Booking $booking): JsonResponse
    {
        $key = $request->string('idempotency_key')->toString() ?: ('mob-bkg-'.$booking->id.'-'.Str::uuid());
        $payment = $this->orchestration->createBookingOrder($request->user(), $booking, $key);

        return response()->json([
            'key_id' => $this->razorpay->keyId(),
            'order_id' => $payment->razorpay_order_id,
            'amount' => $payment->amount,
            'currency' => $payment->currency,
            'checkout_url' => URL::temporarySignedRoute('payments.mobile.checkout', now()->addMinutes(30), ['orderId' => $payment->razorpay_order_id]),
        ]);
    }

    public function lateFeeOrder(Request $request, LateReturnCharge $charge): JsonResponse
    {
        abort_unless((int) $charge->booking?->buyer_id === (int) $request->user()->id, 403);
        $key = $request->string('idempotency_key')->toString() ?: ('mob-lfc-'.$charge->id.'-'.Str::uuid());
        $payment = $this->orchestration->createLateFeeOrder($request->user(), $charge, $key);

        return response()->json([
            'key_id' => $this->razorpay->keyId(),
            'order_id' => $payment->razorpay_order_id,
            'amount' => $payment->amount,
            'currency' => $payment->currency,
            'checkout_url' => URL::temporarySignedRoute('payments.mobile.checkout', now()->addMinutes(30), ['orderId' => $payment->razorpay_order_id]),
        ]);
    }

    public function verify(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'razorpay_order_id' => ['required', 'string'],
            'razorpay_payment_id' => ['required', 'string'],
            'razorpay_signature' => ['required', 'string'],
        ]);

        $record = $this->orchestration->verifyAndCapture(
            $validated['razorpay_order_id'],
            $validated['razorpay_payment_id'],
            $validated['razorpay_signature']
        );

        return response()->json([
            'message' => 'Payment verified.',
            'status' => $record->status instanceof \BackedEnum ? $record->status->value : $record->status,
        ]);
    }

    public function status(string $orderId): JsonResponse
    {
        $record = Payment::where('razorpay_order_id', $orderId)->first()
            ?? OwnerOnboardingPayment::where('razorpay_order_id', $orderId)->firstOrFail();

        return response()->json([
            'order_id' => $orderId,
            'status' => $record->status instanceof \BackedEnum ? $record->status->value : $record->status,
            'amount' => $record->amount,
        ]);
    }
}
