<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\LateReturnCharge;
use App\Models\OwnerOnboardingPayment;
use App\Models\Payment;
use App\Services\PaymentOrchestrationService;
use App\Services\RazorpayService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class PaymentController extends Controller
{
    public function __construct(
        private readonly PaymentOrchestrationService $orchestration,
        private readonly RazorpayService $razorpay,
    ) {}

    public function createOwnerOnboardingOrder(Request $request): JsonResponse
    {
        $idempotencyKey = $request->string('idempotency_key')->toString() ?: ('onb-'.$request->user()->id.'-'.Str::uuid());
        $payment = $this->orchestration->createOwnerOnboardingOrder($request->user(), $idempotencyKey);

        return response()->json([
            'key_id' => $this->razorpay->keyId(),
            'order_id' => $payment->razorpay_order_id,
            'amount' => (int) round((float) $payment->amount * 100),
            'currency' => $payment->currency,
            'name' => config('app.name', 'RentAnything'),
            'description' => 'One-time Owner Registration Fee',
            'prefill' => [
                'name' => $request->user()->name,
                'email' => $request->user()->email,
                'contact' => $request->user()->mobile,
            ],
        ]);
    }

    public function createBookingOrder(Request $request, Booking $booking): JsonResponse
    {
        $idempotencyKey = $request->string('idempotency_key')->toString() ?: ('bkg-'.$booking->id.'-'.Str::uuid());
        $payment = $this->orchestration->createBookingOrder($request->user(), $booking, $idempotencyKey);

        return response()->json([
            'key_id' => $this->razorpay->keyId(),
            'order_id' => $payment->razorpay_order_id,
            'amount' => (int) round((float) $payment->amount * 100),
            'currency' => $payment->currency,
            'name' => config('app.name', 'RentAnything'),
            'description' => "Rental Booking {$booking->booking_reference}",
            'prefill' => [
                'name' => $request->user()->name,
                'email' => $request->user()->email,
                'contact' => $request->user()->mobile,
            ],
        ]);
    }

    public function createLateFeeOrder(Request $request, LateReturnCharge $charge): JsonResponse
    {
        abort_unless((int) $charge->booking?->buyer_id === (int) $request->user()->id, 403);
        $idempotencyKey = $request->string('idempotency_key')->toString() ?: ('lfc-'.$charge->id.'-'.Str::uuid());
        $payment = $this->orchestration->createLateFeeOrder($request->user(), $charge, $idempotencyKey);

        return response()->json([
            'key_id' => $this->razorpay->keyId(),
            'order_id' => $payment->razorpay_order_id,
            'amount' => (int) round((float) $payment->amount * 100),
            'currency' => $payment->currency,
            'name' => config('app.name', 'RentAnything'),
            'description' => "Late Return Fee ({$charge->booking?->booking_reference})",
            'prefill' => [
                'name' => $request->user()->name,
                'email' => $request->user()->email,
                'contact' => $request->user()->mobile,
            ],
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
            'message' => 'Payment verified and captured.',
            'status' => $record->status instanceof \BackedEnum ? $record->status->value : $record->status,
        ]);
    }

    public function mobileHostedCheckout(Request $request, string $orderId): View
    {
        $payment = Payment::where('razorpay_order_id', $orderId)->first()
            ?? OwnerOnboardingPayment::where('razorpay_order_id', $orderId)->firstOrFail();

        return view('payments.mobile-checkout', [
            'keyId' => $this->razorpay->keyId(),
            'orderId' => $orderId,
            'amountPaise' => (int) round((float) $payment->amount * 100),
            'currency' => $payment->currency,
            'user' => $payment->user,
            'deepLinkScheme' => env('MOBILE_DEEPLINK_SCHEME', 'rentanything'),
        ]);
    }
}
