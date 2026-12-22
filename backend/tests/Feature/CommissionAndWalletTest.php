<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\ProductStatus;
use App\Enums\UserRole;
use App\Models\Booking;
use App\Models\Category;
use App\Models\Commission;
use App\Models\OwnerWallet;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Services\BookingService;
use App\Services\PaymentOrchestrationService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CommissionAndWalletTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Setting::setValue('payment', 'razorpay_key_id', 'rzp_test_key', 'string', false);
        Setting::setValue('payment', 'razorpay_key_secret', 'rzp_test_secret', 'secret', false);
    }

    public function test_commission_and_wallet_lifecycle_and_historical_rate_immutability(): void
    {
        Http::fake([
            'https://api.razorpay.com/v1/orders' => Http::response([
                'id' => 'order_comm_001',
                'amount' => 700000,
                'currency' => 'INR',
            ], 200),
        ]);

        $owner = User::factory()->create(['active_role' => UserRole::OWNER]);
        $owner->assignRole(UserRole::OWNER);
        $buyer = User::factory()->create();
        $buyer->assignRole(UserRole::BUYER);
        $admin = User::where('email', 'admin@rentanything.local')->firstOrFail();
        $category = Category::firstOrFail();

        $product = Product::create([
            'owner_id' => $owner->id,
            'category_id' => $category->id,
            'title' => 'Cinema Lens Set',
            'slug' => 'cinema-lens-set',
            'description' => 'Prime cine lenses.',
            'price_per_day' => 2500,
            'security_deposit' => 2000,
            'late_fee_per_day' => 500,
            'quantity' => 1,
            'min_rental_hours' => 1,
            'max_rental_days' => 30,
            'location_address' => 'Indiranagar',
            'city' => 'Bengaluru',
            'status' => ProductStatus::ACTIVE,
        ]);

        $bookingService = app(BookingService::class);
        $paymentService = app(PaymentOrchestrationService::class);

        // 2 days * 2500 = 5000 rental (10% = 500 commission, 4500 owner net) + 2000 deposit (0% commission)
        $booking = $bookingService->createBooking(
            $buyer,
            $product,
            now()->addDays(2)->setTime(10, 0),
            now()->addDays(4)->setTime(10, 0),
            1
        );

        $payment = $paymentService->createBookingOrder($buyer, $booking, 'idem-comm-1');
        $sig = hash_hmac('sha256', 'order_comm_001|pay_comm_001', 'rzp_test_secret');
        $paymentService->verifyAndCapture('order_comm_001', 'pay_comm_001', $sig);

        $wallet = OwnerWallet::where('owner_id', $owner->id)->firstOrFail();
        $this->assertSame(4500.0, (float) $wallet->pending_balance);
        $this->assertSame(500.0, (float) $wallet->total_commission_deducted);
        $this->assertSame(0.0, (float) $wallet->available_balance);

        // Admin changes default commission rate to 20% -> historical record must NOT change
        Setting::setValue('commission', 'default_commission_rate', '20.00', 'decimal', false);

        $bookingService->acceptByOwner($booking->fresh(), $owner);
        $bookingService->confirmHandover($booking->fresh(), $owner);
        $bookingService->confirmReturn($booking->fresh(), $owner, 'good', null, 0);

        $wallet->refresh();
        $this->assertSame(0.0, (float) $wallet->pending_balance);
        $this->assertSame(4500.0, (float) $wallet->available_balance);
        $this->assertSame(4500.0, (float) $wallet->total_earned);

        $commission = Commission::where('booking_id', $booking->id)->firstOrFail();
        $this->assertSame(10.0, (float) $commission->commission_rate);
        $this->assertSame(500.0, (float) $commission->commission_amount);
        $this->assertSame('earned', $commission->status);

        // Admin commission report & CSV export + Owner mobile earnings API
        $this->actingAs($admin)->get('/admin/commissions')->assertOk()->assertSee('500.00');
        $this->actingAs($admin)->get('/admin/commissions/export')->assertOk();

        $this->app['auth']->forgetGuards();
        $ownerToken = $owner->createToken('mobile')->plainTextToken;
        $this->withToken($ownerToken)->getJson('/api/owner/earnings')
            ->assertOk()
            ->assertJsonPath('wallet.available_balance', '4500.00');
    }

    public function test_cancelling_paid_booking_reverses_pending_wallet_and_commission(): void
    {
        Http::fake([
            'https://api.razorpay.com/v1/orders' => Http::response([
                'id' => 'order_rev_001',
                'amount' => 150000,
                'currency' => 'INR',
            ], 200),
        ]);

        $owner = User::factory()->create();
        $owner->assignRole(UserRole::OWNER);
        $buyer = User::factory()->create();
        $category = Category::firstOrFail();

        $product = Product::create([
            'owner_id' => $owner->id,
            'category_id' => $category->id,
            'title' => 'Formal Blazer',
            'slug' => 'formal-blazer',
            'description' => 'Navy blazer.',
            'price_per_day' => 1000,
            'security_deposit' => 500,
            'late_fee_per_day' => 200,
            'quantity' => 1,
            'min_rental_hours' => 1,
            'max_rental_days' => 30,
            'location_address' => 'Koramangala',
            'city' => 'Bengaluru',
            'status' => ProductStatus::ACTIVE,
        ]);

        $bookingService = app(BookingService::class);
        $paymentService = app(PaymentOrchestrationService::class);

        $booking = $bookingService->createBooking($buyer, $product, now()->addDays(2), now()->addDays(3), 1);
        $paymentService->createBookingOrder($buyer, $booking, 'idem-rev-1');
        $sig = hash_hmac('sha256', 'order_rev_001|pay_rev_001', 'rzp_test_secret');
        $paymentService->verifyAndCapture('order_rev_001', 'pay_rev_001', $sig);

        $this->assertSame(900.0, (float) OwnerWallet::where('owner_id', $owner->id)->firstOrFail()->pending_balance);

        $bookingService->cancel($booking->fresh(), $buyer, 'Plans changed');

        $wallet = OwnerWallet::where('owner_id', $owner->id)->firstOrFail();
        $this->assertSame(0.0, (float) $wallet->pending_balance);
        $this->assertSame('reversed', Commission::where('booking_id', $booking->id)->firstOrFail()->status);
    }
}
