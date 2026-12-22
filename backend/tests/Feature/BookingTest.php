<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\ProductStatus;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Dispute;
use App\Models\Product;
use App\Models\User;
use App\Services\BookingService;
use App\Services\PricingService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class BookingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_pricing_service_matches_exact_rental_and_deposit_breakdown(): void
    {
        $owner = User::factory()->create();
        $category = Category::firstOrFail();

        $product = Product::create([
            'owner_id' => $owner->id,
            'category_id' => $category->id,
            'title' => 'DSLR Camera',
            'slug' => 'dslr-camera',
            'description' => 'DSLR camera kit.',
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

        $start = now()->addDays(5)->setTime(10, 0);
        $end = now()->addDays(7)->setTime(10, 0);

        $quote = app(PricingService::class)->calculate($product, $start, $end, 1);

        $this->assertSame('day', $quote['billing_unit']);
        $this->assertSame(2, $quote['billed_units']);
        $this->assertSame(1000.0, $quote['rental_amount']);
        $this->assertSame(2000.0, $quote['security_deposit_amount']);
        $this->assertSame(100.0, $quote['commission_amount']);
        $this->assertSame(900.0, $quote['owner_earning_amount']);
        $this->assertSame(3000.0, $quote['total_payable']);
    }

    public function test_multi_unit_quantity_allows_up_to_three_overlapping_bookings_and_prevents_fourth(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole(UserRole::OWNER);
        $category = Category::firstOrFail();

        $product = Product::create([
            'owner_id' => $owner->id,
            'category_id' => $category->id,
            'title' => 'Sony Camera Trio',
            'slug' => 'sony-camera-trio',
            'description' => '3 identical camera units.',
            'price_per_day' => 500,
            'security_deposit' => 2000,
            'late_fee_per_day' => 200,
            'quantity' => 3,
            'min_rental_hours' => 1,
            'max_rental_days' => 30,
            'location_address' => 'MG Road',
            'city' => 'Bengaluru',
            'status' => ProductStatus::ACTIVE,
        ]);

        $service = app(BookingService::class);
        $start = now()->addDays(3)->setTime(10, 0);
        $end = now()->addDays(5)->setTime(10, 0);

        for ($i = 1; $i <= 3; $i++) {
            $buyer = User::factory()->create();
            $booking = $service->createBooking($buyer, $product, $start, $end, 1);
            $service->transition($booking, BookingStatus::PAYMENT_COMPLETED);
            $service->transition($booking, BookingStatus::PENDING_OWNER_APPROVAL);
        }

        // 4th overlapping booking must fail
        $fourthBuyer = User::factory()->create();
        $this->expectException(ValidationException::class);
        $service->createBooking($fourthBuyer, $product, $start, $end, 1);
    }

    public function test_booking_state_machine_and_handover_return_dispute_lifecycle(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole(UserRole::OWNER);
        $buyer = User::factory()->create();
        $buyer->assignRole(UserRole::BUYER);
        $admin = User::where('email', 'admin@rentanything.local')->firstOrFail();
        $category = Category::firstOrFail();

        $product = Product::create([
            'owner_id' => $owner->id,
            'category_id' => $category->id,
            'title' => 'Cinema Rig',
            'slug' => 'cinema-rig',
            'description' => 'Full cinema rig.',
            'price_per_day' => 1000,
            'security_deposit' => 3000,
            'late_fee_per_day' => 300,
            'quantity' => 1,
            'min_rental_hours' => 1,
            'max_rental_days' => 30,
            'location_address' => 'Indiranagar',
            'city' => 'Bengaluru',
            'status' => ProductStatus::ACTIVE,
        ]);

        $token = $buyer->createToken('mobile')->plainTextToken;
        $start = now()->addDays(4)->setTime(10, 0)->toIso8601String();
        $end = now()->addDays(6)->setTime(10, 0)->toIso8601String();

        $this->postJson('/api/bookings/quote', [
            'product_id' => $product->id,
            'start_at' => $start,
            'end_at' => $end,
            'quantity' => 1,
        ])->assertOk()->assertJsonPath('breakdown.total_payable', 5000);

        $created = $this->withToken($token)->postJson('/api/bookings', [
            'product_id' => $product->id,
            'start_at' => $start,
            'end_at' => $end,
            'quantity' => 1,
        ])->assertCreated();

        $bookingId = $created->json('booking.id');
        $service = app(BookingService::class);
        $booking = \App\Models\Booking::findOrFail($bookingId);

        // Cannot jump directly from pending_payment to rented_out
        try {
            $service->transition($booking, BookingStatus::RENTED_OUT);
            $this->fail('Expected ValidationException on invalid state transition.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }

        $service->transition($booking, BookingStatus::PAYMENT_COMPLETED);
        $service->transition($booking, BookingStatus::PENDING_OWNER_APPROVAL);

        $ownerToken = $owner->createToken('owner-mobile')->plainTextToken;

        $this->app['auth']->forgetGuards();
        $this->withToken($ownerToken)->postJson("/api/owner/bookings/{$bookingId}/accept")->assertOk();
        $this->withToken($ownerToken)->postJson("/api/owner/bookings/{$bookingId}/ready")->assertOk();
        $this->withToken($ownerToken)->postJson("/api/owner/bookings/{$bookingId}/handover")->assertOk();

        // Buyer extends return by 1 day
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->postJson("/api/bookings/{$bookingId}/extend", [
            'end_at' => now()->addDays(7)->setTime(10, 0)->toDateTimeString(),
        ])->assertOk();

        $this->assertSame(3, $booking->fresh()->billed_units);

        // Owner reports damage on return -> disputed
        $this->app['auth']->forgetGuards();
        $this->withToken($ownerToken)->postJson("/api/owner/bookings/{$bookingId}/return", [
            'condition_status' => 'damaged',
            'damage_notes' => 'Scratched matte box.',
            'additional_damage_charge' => 500,
        ])->assertOk();

        $this->assertSame(BookingStatus::DISPUTED, $booking->fresh()->status);

        // Buyer raises dispute via Mobile API & Admin resolves via Web Panel
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->postJson("/api/bookings/{$bookingId}/dispute", [
            'reason' => 'Scratch was pre-existing',
            'description' => 'Pre-existing cosmetic mark noted at pickup.',
        ])->assertCreated();

        $dispute = Dispute::where('booking_id', $bookingId)->firstOrFail();
        $this->actingAs($admin)->post("/admin/disputes/{$dispute->id}/resolve", [
            'status' => 'resolved_buyer',
            'resolution_notes' => 'Waived damage charge after photo review.',
        ])->assertRedirect();

        $this->assertSame(BookingStatus::COMPLETED, $booking->fresh()->status);
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson("/api/bookings/{$bookingId}")
            ->assertOk()
            ->assertJsonPath('booking.booking_reference', $booking->booking_reference);
    }
}
