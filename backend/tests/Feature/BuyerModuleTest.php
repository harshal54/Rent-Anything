<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\ProductStatus;
use App\Enums\UserRole;
use App\Models\Booking;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductBlockedDate;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BuyerModuleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_catalog_multi_filters_and_date_availability_filtering(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole(UserRole::OWNER);
        $category = Category::where('slug', 'cameras-photography')->firstOrFail();

        $camA = Product::create([
            'owner_id' => $owner->id,
            'category_id' => $category->id,
            'title' => 'Nikon Z8 Body',
            'slug' => 'nikon-z8-body',
            'description' => 'High-res mirrorless body.',
            'price_per_day' => 2200,
            'price_per_hour' => 400,
            'security_deposit' => 8000,
            'late_fee_per_day' => 500,
            'quantity' => 1,
            'location_address' => 'Jayanagar',
            'city' => 'Bengaluru',
            'status' => ProductStatus::ACTIVE,
        ]);

        $camB = Product::create([
            'owner_id' => $owner->id,
            'category_id' => $category->id,
            'title' => 'Fujifilm X-T5',
            'slug' => 'fujifilm-xt5',
            'description' => 'Compact travel camera.',
            'price_per_day' => 1100,
            'security_deposit' => 4000,
            'late_fee_per_day' => 250,
            'quantity' => 2,
            'location_address' => 'Bandra',
            'city' => 'Mumbai',
            'status' => ProductStatus::ACTIVE,
        ]);

        $start = now()->addDays(2)->setTime(10, 0);
        $end = now()->addDays(4)->setTime(10, 0);

        // Block all 1 unit of camA during requested range
        ProductBlockedDate::create([
            'product_id' => $camA->id,
            'blocked_start_at' => $start->copy()->subHour(),
            'blocked_end_at' => $end->copy()->addHour(),
            'blocked_quantity' => 1,
            'reason' => 'Maintenance',
        ]);

        // Availability filter should exclude camA and keep camB via Mobile Catalog API
        $this->getJson('/api/products?start_at='.urlencode($start->toDateTimeString()).'&end_at='.urlencode($end->toDateTimeString()))
            ->assertOk()
            ->assertSee('Fujifilm X-T5')
            ->assertDontSee('Nikon Z8 Body');

        // API catalog endpoints
        $this->getJson('/api/categories')->assertOk()->assertJsonStructure(['categories']);
        $this->getJson('/api/products?rental_type=hourly&city=Bengaluru')
            ->assertOk()
            ->assertJsonPath('data.0.slug', 'nikon-z8-body');

        $this->getJson("/api/products/{$camA->id}/availability?start_at=".urlencode($start->toDateTimeString()).'&end_at='.urlencode($end->toDateTimeString()))
            ->assertOk()
            ->assertJson([
                'total_quantity' => 1,
                'available_quantity' => 0,
            ]);
    }

    public function test_buyer_saved_addresses_and_completed_booking_review_updates_product_rating(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole(UserRole::OWNER);
        $buyer = User::factory()->create();
        $buyer->assignRole(UserRole::BUYER);

        $category = Category::firstOrFail();
        $product = Product::create([
            'owner_id' => $owner->id,
            'category_id' => $category->id,
            'title' => 'Tuxedo Suit Black',
            'slug' => 'tuxedo-suit-black',
            'description' => 'Tailored formal tuxedo.',
            'price_per_day' => 800,
            'security_deposit' => 2000,
            'late_fee_per_day' => 200,
            'quantity' => 2,
            'location_address' => 'Connaught Place',
            'city' => 'Delhi',
            'status' => ProductStatus::ACTIVE,
        ]);

        $buyerToken = $buyer->createToken('mobile')->plainTextToken;

        $this->withToken($buyerToken)->postJson('/api/addresses', [
            'label' => 'Office',
            'address' => 'Cyber Hub Tower B',
            'city' => 'Gurugram',
            'postal_code' => '122002',
        ])->assertCreated();

        $this->assertCount(1, $buyer->fresh()->buyerProfile->saved_addresses_json);

        $booking = Booking::create([
            'booking_reference' => 'RN-TEST-001',
            'product_id' => $product->id,
            'buyer_id' => $buyer->id,
            'owner_id' => $owner->id,
            'quantity' => 1,
            'start_at' => now()->subDays(3),
            'end_at' => now()->subDays(1),
            'billing_unit' => 'day',
            'billed_units' => 2,
            'unit_price_snapshot' => 800,
            'rental_amount' => 1600,
            'security_deposit_amount' => 2000,
            'commission_rate_snapshot' => 10,
            'commission_amount' => 160,
            'owner_earning_amount' => 1440,
            'late_fee_rate_snapshot' => 200,
            'total_payable' => 3600,
            'status' => BookingStatus::COMPLETED,
        ]);

        $this->withToken($buyerToken)->postJson("/api/bookings/{$booking->id}/review", [
            'rating' => 5,
            'comment' => 'Crisp fit and clean delivery!',
        ])->assertCreated();

        $product->refresh();
        $this->assertSame(1, $product->total_reviews);
        $this->assertSame(5.0, (float) $product->avg_rating);

        // Authenticated buyer who returned the item sees eligible_review_booking_id
        $this->withToken($buyerToken)->getJson('/api/products/tuxedo-suit-black')
            ->assertOk()
            ->assertJsonPath('product.total_reviews', 1)
            ->assertJsonPath('eligible_review_booking_id', $booking->id)
            ->assertJsonPath('my_review.rating', 5);

        // Unrelated user who has NOT rented & returned this item cannot review
        $stranger = User::factory()->create();
        $stranger->assignRole(UserRole::BUYER);
        $strangerToken = $stranger->createToken('mobile')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->withToken($strangerToken)->getJson('/api/products/tuxedo-suit-black')
            ->assertOk()
            ->assertJsonPath('eligible_review_booking_id', null);
        $this->withToken($strangerToken)->postJson("/api/bookings/{$booking->id}/review", [
            'rating' => 1,
            'comment' => 'Fake review',
        ])->assertForbidden();
    }
}
