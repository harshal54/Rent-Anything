<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\ProductStatus;
use App\Enums\UserRole;
use App\Models\Booking;
use App\Models\Category;
use App\Models\LateReturnCharge;
use App\Models\OwnerWallet;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\BookingStatusNotification;
use App\Services\LateFeeService;
use App\Services\PaymentOrchestrationService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class LateFeeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Setting::setValue('payment', 'razorpay_key_id', 'rzp_test_key', 'string', false);
        Setting::setValue('payment', 'razorpay_key_secret', 'rzp_test_secret', 'secret', false);
    }

    public function test_grace_period_and_exact_two_day_overdue_late_fee_and_razorpay_settlement(): void
    {
        Notification::fake();
        Http::fake([
            'https://api.razorpay.com/v1/orders' => Http::response([
                'id' => 'order_late_001',
                'amount' => 40000,
                'currency' => 'INR',
            ], 200),
        ]);

        $owner = User::factory()->create();
        $owner->assignRole(UserRole::OWNER);
        $buyer = User::factory()->create();
        $buyer->assignRole(UserRole::BUYER);
        $category = Category::firstOrFail();

        $product = Product::create([
            'owner_id' => $owner->id,
            'category_id' => $category->id,
            'title' => 'DSLR Camera',
            'slug' => 'dslr-camera-late',
            'description' => 'DSLR camera.',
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

        $scheduledReturn = now()->subDays(2)->setTime(10, 0);
        $booking = Booking::create([
            'booking_reference' => 'RN-LATE-001',
            'product_id' => $product->id,
            'buyer_id' => $buyer->id,
            'owner_id' => $owner->id,
            'quantity' => 1,
            'start_at' => $scheduledReturn->copy()->subDays(2),
            'end_at' => $scheduledReturn,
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
            'status' => BookingStatus::RENTED_OUT,
        ]);

        $lateService = app(LateFeeService::class);

        // Inside 60-minute grace window -> no charge
        $this->assertNull($lateService->assessLateCharge($booking, $scheduledReturn->copy()->addMinutes(45)));

        // Exactly 48 hours past return (2 days * 200 = 400; 10% commission = 40; owner net = 360)
        $charge = $lateService->assessLateCharge($booking->fresh(), $scheduledReturn->copy()->addHours(48));

        $this->assertNotNull($charge);
        $this->assertSame(2, $charge->billable_late_days);
        $this->assertSame(400.0, (float) $charge->calculated_amount);
        $this->assertSame(40.0, (float) $charge->commission_amount);
        $this->assertSame(360.0, (float) $charge->owner_amount);
        $this->assertSame(BookingStatus::OVERDUE, $booking->fresh()->status);

        Notification::assertSentTo($buyer, BookingStatusNotification::class);
        Notification::assertSentTo($owner, BookingStatusNotification::class);

        // Pay late fee through Razorpay
        $paymentService = app(PaymentOrchestrationService::class);
        $paymentService->createLateFeeOrder($buyer, $charge, 'idem-late-1');
        $sig = hash_hmac('sha256', 'order_late_001|pay_late_001', 'rzp_test_secret');
        $paymentService->verifyAndCapture('order_late_001', 'pay_late_001', $sig);

        $this->assertSame('paid', $charge->fresh()->status);
        $this->assertSame(360.0, (float) OwnerWallet::where('owner_id', $owner->id)->firstOrFail()->available_balance);
    }

    public function test_scheduler_commands_waiving_and_reminders(): void
    {
        Notification::fake();

        $owner = User::factory()->create();
        $buyer = User::factory()->create();
        $admin = User::where('email', 'admin@rentanything.local')->firstOrFail();
        $category = Category::firstOrFail();

        $product = Product::create([
            'owner_id' => $owner->id,
            'category_id' => $category->id,
            'title' => 'Projector Kit',
            'slug' => 'projector-kit',
            'description' => 'HD projector.',
            'price_per_day' => 500,
            'security_deposit' => 1000,
            'late_fee_per_day' => 300,
            'quantity' => 1,
            'min_rental_hours' => 1,
            'max_rental_days' => 30,
            'location_address' => 'HSR',
            'city' => 'Bengaluru',
            'status' => ProductStatus::ACTIVE,
        ]);

        // Overdue booking
        $overdue = Booking::create([
            'booking_reference' => 'RN-CMD-001',
            'product_id' => $product->id,
            'buyer_id' => $buyer->id,
            'owner_id' => $owner->id,
            'quantity' => 1,
            'start_at' => now()->subDays(3),
            'end_at' => now()->subHours(5),
            'billing_unit' => 'day',
            'billed_units' => 1,
            'unit_price_snapshot' => 500,
            'rental_amount' => 500,
            'security_deposit_amount' => 1000,
            'commission_rate_snapshot' => 10,
            'commission_amount' => 50,
            'owner_earning_amount' => 450,
            'late_fee_rate_snapshot' => 300,
            'total_payable' => 1500,
            'status' => BookingStatus::RENTED_OUT,
        ]);

        // Upcoming pickup within 1 hour -> should receive reminder once
        $upcoming = Booking::create([
            'booking_reference' => 'RN-REM-001',
            'product_id' => $product->id,
            'buyer_id' => $buyer->id,
            'owner_id' => $owner->id,
            'quantity' => 1,
            'start_at' => now()->addMinutes(45),
            'end_at' => now()->addDays(1),
            'billing_unit' => 'day',
            'billed_units' => 1,
            'unit_price_snapshot' => 500,
            'rental_amount' => 500,
            'security_deposit_amount' => 1000,
            'commission_rate_snapshot' => 10,
            'commission_amount' => 50,
            'owner_earning_amount' => 450,
            'late_fee_rate_snapshot' => 300,
            'total_payable' => 1500,
            'status' => BookingStatus::CONFIRMED,
        ]);

        $this->artisan('rentals:check-overdue')->assertSuccessful();
        $this->artisan('rentals:send-reminders')->assertSuccessful();

        $charge = LateReturnCharge::where('booking_id', $overdue->id)->firstOrFail();
        $this->actingAs($admin)->post("/admin/late-charges/{$charge->id}/waive")->assertRedirect();
        $this->assertSame('waived', $charge->fresh()->status);
        $this->assertSame(0.0, (float) $overdue->fresh()->late_fee_total);

        Notification::assertSentToTimes($buyer, BookingStatusNotification::class, 2);
    }
}
