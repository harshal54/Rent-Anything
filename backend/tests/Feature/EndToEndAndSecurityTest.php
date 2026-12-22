<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\ProductStatus;
use App\Enums\UserRole;
use App\Models\Booking;
use App\Models\Category;
use App\Models\EmailOtp;
use App\Models\LateReturnCharge;
use App\Models\OwnerPayout;
use App\Models\OwnerProfile;
use App\Models\OwnerVerification;
use App\Models\OwnerWallet;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Services\LateFeeService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class EndToEndAndSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Setting::setValue('payment', 'razorpay_key_id', 'rzp_live_public_key', 'string', false);
        Setting::setValue('payment', 'razorpay_key_secret', 'super_secret_rzp_key', 'secret', false);
        Setting::setValue('payment', 'razorpay_webhook_secret', 'super_secret_wh_key', 'secret', false);
    }

    public function test_full_end_to_end_marketplace_lifecycle(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        Mail::fake();

        $orderCounter = 0;
        Http::fake([
            'https://api.razorpay.com/v1/orders' => function () use (&$orderCounter) {
                $orderCounter++;

                return Http::response([
                    'id' => "order_e2e_{$orderCounter}",
                    'amount' => 100000,
                    'currency' => 'INR',
                ], 200);
            },
            'https://api.razorpay.com/v1/payments/*/refund' => Http::response([
                'id' => 'rfnd_e2e_1',
                'amount' => 200000,
                'status' => 'processed',
            ], 200),
        ]);

        $admin = User::where('email', 'admin@rentanything.local')->firstOrFail();

        // 1. Register Owner via API & verify via 6-digit Email OTP
        $ownerReg = $this->postJson('/api/register', [
            'name' => 'E2E Owner',
            'email' => 'e2e.owner@example.com',
            'mobile' => '+919800000001',
            'password' => 'StrongPass@123',
            'password_confirmation' => 'StrongPass@123',
            'role' => 'owner',
        ])->assertCreated()
            ->assertJson(['otp_required' => true]);
        $owner = User::findOrFail($ownerReg->json('user.id'));
        EmailOtp::where('user_id', $owner->id)->update(['otp_hash' => Hash::make('112233')]);
        $ownerVerify = $this->postJson('/api/email/verify-otp', [
            'email' => 'e2e.owner@example.com',
            'otp' => '112233',
        ])->assertOk();
        $owner->ownerProfile->update([
            'bank_account_name' => 'E2E Owner',
            'bank_account_number_enc' => '112233445566',
            'bank_ifsc' => 'SBIN0001122',
        ]);

        // 2. Owner submits KYC & Admin approves
        $ownerToken = $ownerVerify->json('token');
        $this->withToken($ownerToken)->post('/api/owner/verification', [
            'document_type' => 'pan',
            'document_number' => 'ABCDE9999K',
            'front_file' => UploadedFile::fake()->image('kyc.jpg'),
        ])->assertCreated();

        $verification = OwnerVerification::where('user_id', $owner->id)->firstOrFail();
        $this->actingAs($admin)->post("/admin/verifications/{$verification->id}/review", ['decision' => 'approve'])->assertRedirect();
        $this->app['auth']->forgetGuards();

        // 3. Owner pays ₹999 registration fee via Razorpay -> unlocks product listing
        $onbOrder = $this->withToken($ownerToken)->postJson('/api/payments/owner-onboarding/order', [
            'idempotency_key' => 'e2e-onb-1',
        ])->assertOk()->json('order_id');

        $this->withToken($ownerToken)->postJson('/api/payments/verify', [
            'razorpay_order_id' => $onbOrder,
            'razorpay_payment_id' => 'pay_e2e_onb',
            'razorpay_signature' => hash_hmac('sha256', "{$onbOrder}|pay_e2e_onb", 'super_secret_rzp_key'),
        ])->assertOk();

        $this->assertTrue($owner->fresh()->canListProducts());

        // 4. Owner lists product & Admin approves
        $category = Category::firstOrFail();
        $prodRes = $this->withToken($ownerToken)->postJson('/api/owner/products', [
            'title' => 'DJI Mavic 3 Pro',
            'category_id' => $category->id,
            'description' => 'Triple-camera flagship drone kit.',
            'price_per_day' => 1500,
            'security_deposit' => 2000,
            'late_fee_per_day' => 300,
            'quantity' => 2,
            'min_rental_hours' => 24,
            'max_rental_days' => 14,
            'location_address' => 'Koramangala',
            'city' => 'Bengaluru',
        ])->assertCreated();

        $product = Product::findOrFail($prodRes->json('product.id'));
        $this->actingAs($admin)->post("/admin/products/{$product->id}/review", ['decision' => 'approve'])->assertRedirect();
        $this->app['auth']->forgetGuards();

        // 5. Buyer registers, verifies via 6-digit OTP, books 2 units for 2 days (₹6000 rental + ₹4000 deposit = ₹10000)
        $buyerReg = $this->postJson('/api/register', [
            'name' => 'E2E Buyer',
            'email' => 'e2e.buyer@example.com',
            'mobile' => '+919800000002',
            'password' => 'StrongPass@123',
            'password_confirmation' => 'StrongPass@123',
            'role' => 'buyer',
        ])->assertCreated();
        $buyer = User::findOrFail($buyerReg->json('user.id'));
        EmailOtp::where('user_id', $buyer->id)->update(['otp_hash' => Hash::make('445566')]);
        $buyerVerify = $this->postJson('/api/email/verify-otp', [
            'email' => 'e2e.buyer@example.com',
            'otp' => '445566',
        ])->assertOk();
        $buyerToken = $buyerVerify->json('token');

        $this->app['auth']->forgetGuards();
        $bookingRes = $this->withToken($buyerToken)->postJson('/api/bookings', [
            'product_id' => $product->id,
            'start_at' => now()->addDays(2)->setTime(10, 0)->toIso8601String(),
            'end_at' => now()->addDays(4)->setTime(10, 0)->toIso8601String(),
            'quantity' => 2,
        ])->assertCreated();

        $booking = Booking::findOrFail($bookingRes->json('booking.id'));
        $this->assertSame(6000.0, (float) $booking->rental_amount);
        $this->assertSame(4000.0, (float) $booking->security_deposit_amount);
        $this->assertSame(10000.0, (float) $booking->total_payable);
        $this->assertSame(600.0, (float) $booking->commission_amount);
        $this->assertSame(5400.0, (float) $booking->owner_earning_amount);

        // 6. Buyer pays rental + deposit
        $bkgOrder = $this->withToken($buyerToken)->postJson("/api/payments/bookings/{$booking->id}/order", [
            'idempotency_key' => 'e2e-bkg-1',
        ])->assertOk()->json('order_id');

        $this->withToken($buyerToken)->postJson('/api/payments/verify', [
            'razorpay_order_id' => $bkgOrder,
            'razorpay_payment_id' => 'pay_e2e_bkg',
            'razorpay_signature' => hash_hmac('sha256', "{$bkgOrder}|pay_e2e_bkg", 'super_secret_rzp_key'),
        ])->assertOk();

        // 7. Owner accepts & hands over
        $this->app['auth']->forgetGuards();
        $this->withToken($ownerToken)->postJson("/api/owner/bookings/{$booking->id}/accept")->assertOk();
        $this->withToken($ownerToken)->postJson("/api/owner/bookings/{$booking->id}/handover")->assertOk();

        // 8. Simulate 1 day overdue & buyer pays late fee (2 units * ₹300 = ₹600; 10% comm = ₹60; owner = ₹540)
        $lateCharge = app(LateFeeService::class)->assessLateCharge(
            $booking->fresh(),
            $booking->end_at->copy()->addHours(20)
        );
        $this->assertNotNull($lateCharge);
        $this->assertSame(600.0, (float) $lateCharge->calculated_amount);

        $this->app['auth']->forgetGuards();
        $lateOrder = $this->withToken($buyerToken)->postJson("/api/payments/late-charges/{$lateCharge->id}/order", [
            'idempotency_key' => 'e2e-late-1',
        ])->assertOk()->json('order_id');

        $this->withToken($buyerToken)->postJson('/api/payments/verify', [
            'razorpay_order_id' => $lateOrder,
            'razorpay_payment_id' => 'pay_e2e_late',
            'razorpay_signature' => hash_hmac('sha256', "{$lateOrder}|pay_e2e_late", 'super_secret_rzp_key'),
        ])->assertOk();

        // 9. Owner confirms good return -> releases ₹5400 pending to available (total available = ₹5400 + ₹540 = ₹5940)
        $this->app['auth']->forgetGuards();
        $this->withToken($ownerToken)->postJson("/api/owner/bookings/{$booking->id}/return", [
            'condition_status' => 'good',
        ])->assertOk();

        $wallet = OwnerWallet::where('owner_id', $owner->id)->firstOrFail();
        $this->assertSame(5940.0, (float) $wallet->available_balance);
        $this->assertSame(BookingStatus::COMPLETED, $booking->fresh()->status);

        // 10. Owner requests payout & Admin processes it; Admin also releases security deposit
        $poutRes = $this->withToken($ownerToken)->postJson('/api/owner/payouts', ['amount' => 5940])->assertCreated();
        $payout = OwnerPayout::findOrFail($poutRes->json('payout.id'));

        $this->actingAs($admin)->post("/admin/payouts/{$payout->id}/review", ['decision' => 'process'])->assertRedirect();
        $this->assertSame(5940.0, (float) $wallet->fresh()->withdrawn_balance);

        $deposit = $booking->fresh()->securityDeposit;
        $this->actingAs($admin)->post("/admin/deposits/{$deposit->id}/release", [
            'refund_amount' => 4000,
            'reason' => 'Safe return confirmed',
        ])->assertRedirect();
        $this->assertSame('refunded', $deposit->fresh()->status);
    }

    public function test_security_boundaries_secret_isolation_and_query_efficiency(): void
    {
        // Secrets must be encrypted in DB and never leaked via public catalog
        $rawSecret = DB::table('settings')->where('key', 'razorpay_key_secret')->value('value');
        $this->assertNotSame('super_secret_rzp_key', $rawSecret);

        $owner = User::factory()->create();
        $owner->assignRole(UserRole::BUYER);
        $owner->assignRole(UserRole::OWNER);
        $buyerA = User::factory()->create();
        $buyerA->assignRole(UserRole::BUYER);
        $buyerB = User::factory()->create();
        $buyerB->assignRole(UserRole::BUYER);
        $category = Category::firstOrFail();

        for ($i = 1; $i <= 15; $i++) {
            Product::create([
                'owner_id' => $owner->id,
                'category_id' => $category->id,
                'title' => "Rental Item {$i}",
                'slug' => "rental-item-{$i}",
                'description' => 'Sample item.',
                'price_per_day' => 500 + $i,
                'security_deposit' => 1000,
                'late_fee_per_day' => 100,
                'quantity' => 2,
                'location_address' => 'Street '.$i,
                'city' => 'Bengaluru',
                'status' => ProductStatus::ACTIVE,
            ]);
        }

        $product = Product::firstOrFail();

        $ownerToken = $owner->createToken('owner-sec')->plainTextToken;
        $buyerBToken = $buyerB->createToken('buyer-b-sec')->plainTextToken;

        // Owner cannot self-book
        $this->withToken($ownerToken)->postJson('/api/bookings', [
            'product_id' => $product->id,
            'start_at' => now()->addDays(2)->toDateTimeString(),
            'end_at' => now()->addDays(4)->toDateTimeString(),
            'quantity' => 1,
        ])->assertStatus(422)->assertJsonValidationErrors('product_id');

        // Buyer B cannot inspect or cancel Buyer A's booking
        $booking = Booking::create([
            'booking_reference' => 'RN-SEC-001',
            'product_id' => $product->id,
            'buyer_id' => $buyerA->id,
            'owner_id' => $owner->id,
            'quantity' => 1,
            'start_at' => now()->addDays(2),
            'end_at' => now()->addDays(3),
            'billing_unit' => 'day',
            'billed_units' => 1,
            'unit_price_snapshot' => 500,
            'rental_amount' => 500,
            'security_deposit_amount' => 1000,
            'commission_rate_snapshot' => 10,
            'commission_amount' => 50,
            'owner_earning_amount' => 450,
            'late_fee_rate_snapshot' => 100,
            'total_payable' => 1500,
            'status' => BookingStatus::PENDING_PAYMENT,
        ]);

        $this->app['auth']->forgetGuards();
        $this->withToken($buyerBToken)->getJson("/api/bookings/{$booking->id}")->assertForbidden();
        $this->withToken($buyerBToken)->postJson("/api/bookings/{$booking->id}/cancel", ['reason' => 'Hijack'])->assertForbidden();

        // Eager loading query bound check on /api/products (15 items should not trigger N+1 queries)
        DB::enableQueryLog();
        $this->getJson('/api/products?per_page=15')->assertOk();
        $queryCount = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertLessThanOrEqual(8, $queryCount, "Expected eager-loaded catalog query count <= 8, got {$queryCount}");
    }
}
