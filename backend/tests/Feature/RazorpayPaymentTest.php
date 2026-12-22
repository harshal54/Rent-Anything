<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\KycStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProductStatus;
use App\Enums\UserRole;
use App\Models\Booking;
use App\Models\Category;
use App\Models\OwnerProfile;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RazorpayPaymentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        Setting::setValue('payment', 'razorpay_key_id', 'rzp_test_key123', 'string', false);
        Setting::setValue('payment', 'razorpay_key_secret', 'rzp_test_secret_abc', 'secret', false);
        Setting::setValue('payment', 'razorpay_webhook_secret', 'whsec_test_xyz', 'secret', false);
    }

    public function test_owner_onboarding_order_idempotency_signature_verification_and_duplicate_guard(): void
    {
        Http::fake([
            'https://api.razorpay.com/v1/orders' => Http::response([
                'id' => 'order_onb_001',
                'amount' => 99900,
                'currency' => 'INR',
                'status' => 'created',
            ], 200),
        ]);

        $owner = User::factory()->create(['active_role' => UserRole::OWNER]);
        $owner->assignRole(UserRole::OWNER);
        OwnerProfile::create([
            'user_id' => $owner->id,
            'kyc_status' => KycStatus::APPROVED,
        ]);

        $ownerToken = $owner->createToken('owner-mobile')->plainTextToken;

        // Idempotent order creation
        $r1 = $this->withToken($ownerToken)->postJson('/api/payments/owner-onboarding/order', [
            'idempotency_key' => 'idem-onb-1',
        ])->assertOk();

        $r2 = $this->withToken($ownerToken)->postJson('/api/payments/owner-onboarding/order', [
            'idempotency_key' => 'idem-onb-1',
        ])->assertOk();

        $this->assertSame('order_onb_001', $r1->json('order_id'));
        $this->assertSame('order_onb_001', $r2->json('order_id'));
        Http::assertSentCount(1);

        // Invalid signature rejected
        $this->withToken($ownerToken)->postJson('/api/payments/verify', [
            'razorpay_order_id' => 'order_onb_001',
            'razorpay_payment_id' => 'pay_onb_001',
            'razorpay_signature' => 'tampered_sig',
        ])->assertStatus(422);

        // Valid HMAC signature captured -> activates listing permission
        $sig = hash_hmac('sha256', 'order_onb_001|pay_onb_001', 'rzp_test_secret_abc');
        $this->withToken($ownerToken)->postJson('/api/payments/verify', [
            'razorpay_order_id' => 'order_onb_001',
            'razorpay_payment_id' => 'pay_onb_001',
            'razorpay_signature' => $sig,
        ])->assertOk()->assertJson(['status' => 'paid']);

        $this->assertTrue($owner->fresh()->canListProducts());

        // Duplicate payment blocked after fee already paid
        $this->withToken($ownerToken)->postJson('/api/payments/owner-onboarding/order', [
            'idempotency_key' => 'idem-onb-2',
        ])->assertStatus(422);
    }

    public function test_rental_booking_payment_webhook_security_deposit_and_refund(): void
    {
        Http::fake([
            'https://api.razorpay.com/v1/orders' => Http::response([
                'id' => 'order_bkg_001',
                'amount' => 300000,
                'currency' => 'INR',
                'status' => 'created',
            ], 200),
            'https://api.razorpay.com/v1/payments/*/refund' => Http::response([
                'id' => 'rfnd_001',
                'amount' => 200000,
                'status' => 'processed',
            ], 200),
        ]);

        $owner = User::factory()->create();
        $owner->assignRole(UserRole::OWNER);
        $buyer = User::factory()->create();
        $buyer->assignRole(UserRole::BUYER);
        $admin = User::where('email', 'admin@rentanything.local')->firstOrFail();
        $category = Category::firstOrFail();

        $product = Product::create([
            'owner_id' => $owner->id,
            'category_id' => $category->id,
            'title' => 'DSLR Camera Pro',
            'slug' => 'dslr-camera-pro',
            'description' => 'Camera rental.',
            'price_per_day' => 500,
            'security_deposit' => 2000,
            'late_fee_per_day' => 200,
            'quantity' => 1,
            'min_rental_hours' => 1,
            'max_rental_days' => 30,
            'location_address' => 'MG Road',
            'city' => 'Bengaluru',
            'status' => ProductStatus::ACTIVE,
        ]);

        $booking = Booking::create([
            'booking_reference' => 'RN-PAY-001',
            'product_id' => $product->id,
            'buyer_id' => $buyer->id,
            'owner_id' => $owner->id,
            'quantity' => 1,
            'start_at' => now()->addDays(2),
            'end_at' => now()->addDays(4),
            'billing_unit' => 'day',
            'billed_units' => 2,
            'unit_price_snapshot' => 500,
            'rental_amount' => 1000,
            'security_deposit_amount' => 2000,
            'commission_rate_snapshot' => 10,
            'commission_amount' => 100,
            'owner_earning_amount' => 900,
            'late_fee_rate_snapshot' => 200,
            'total_payable' => 3000,
            'status' => BookingStatus::PENDING_PAYMENT,
        ]);

        $token = $buyer->createToken('mobile')->plainTextToken;
        $orderResp = $this->withToken($token)->postJson("/api/payments/bookings/{$booking->id}/order", [
            'idempotency_key' => 'idem-bkg-1',
        ])->assertOk();

        $this->assertStringContainsString('signature=', $orderResp->json('checkout_url'));

        // Reject unsigned/invalid webhook
        $webhookBody = json_encode([
            'event' => 'payment.captured',
            'payload' => [
                'payment' => [
                    'entity' => [
                        'id' => 'pay_bkg_001',
                        'order_id' => 'order_bkg_001',
                    ],
                ],
            ],
        ]);

        $this->call('POST', '/webhooks/razorpay', [], [], [], [
            'HTTP_X-Razorpay-Signature' => 'bad_webhook_sig',
            'CONTENT_TYPE' => 'application/json',
        ], $webhookBody)->assertStatus(400);

        // Valid webhook captures payment & holds security deposit
        $whSig = hash_hmac('sha256', $webhookBody, 'whsec_test_xyz');
        $this->call('POST', '/webhooks/razorpay', [], [], [], [
            'HTTP_X-Razorpay-Signature' => $whSig,
            'CONTENT_TYPE' => 'application/json',
        ], $webhookBody)->assertOk();

        $payment = Payment::where('razorpay_order_id', 'order_bkg_001')->firstOrFail();
        $this->assertSame(PaymentStatus::CAPTURED, $payment->status);
        $this->assertSame(BookingStatus::PENDING_OWNER_APPROVAL, $booking->fresh()->status);
        $this->assertDatabaseHas('security_deposits', [
            'booking_id' => $booking->id,
            'held_amount' => 2000.00,
            'status' => 'held',
        ]);

        // Admin releases security deposit via Razorpay refund
        $deposit = $booking->fresh()->securityDeposit;
        $this->actingAs($admin)->post("/admin/deposits/{$deposit->id}/release", [
            'refund_amount' => 2000,
            'reason' => 'Safe return confirmed',
        ])->assertRedirect();

        $this->assertDatabaseHas('refunds', [
            'payment_id' => $payment->id,
            'razorpay_refund_id' => 'rfnd_001',
            'amount' => 2000.00,
        ]);
        $this->assertSame('refunded', $deposit->fresh()->status);
    }
}
