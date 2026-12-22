<?php

namespace Tests\Feature;

use App\Enums\KycStatus;
use App\Enums\ProductStatus;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\OwnerProfile;
use App\Models\OwnerVerification;
use App\Models\Product;
use App\Models\User;
use App\Services\OwnerOnboardingService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OwnerModuleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_owner_kyc_upload_admin_approval_and_onboarding_gate(): void
    {
        Storage::fake('local');
        $owner = User::factory()->create(['active_role' => UserRole::OWNER]);
        $owner->assignRole(UserRole::BUYER);
        $owner->assignRole(UserRole::OWNER);
        $profile = OwnerProfile::create(['user_id' => $owner->id]);
        $ownerToken = $owner->createToken('mobile')->plainTextToken;

        $this->withToken($ownerToken)->post('/api/owner/verification', [
            'document_type' => 'pan',
            'document_number' => 'ABCDE1234F',
            'front_file' => UploadedFile::fake()->image('pan-front.jpg'),
        ])->assertCreated();

        $verification = OwnerVerification::where('user_id', $owner->id)->firstOrFail();
        $this->assertSame('******234F', $verification->document_number_masked);
        Storage::disk('local')->assertExists($verification->front_file_path);

        $category = Category::where('slug', 'cameras-photography')->firstOrFail();

        // Cannot list before registration payment + admin approval
        $this->withToken($ownerToken)->postJson('/api/owner/products', [
            'title' => 'Locked Camera',
            'category_id' => $category->id,
        ])->assertForbidden();

        $admin = User::where('email', 'admin@rentanything.local')->firstOrFail();
        $this->actingAs($admin)->post("/admin/verifications/{$verification->id}/review", [
            'decision' => 'approve',
        ])->assertRedirect();

        // Still locked until onboarding fee is paid
        $this->assertSame(KycStatus::APPROVED, $profile->fresh()->kyc_status);
        $this->assertFalse($owner->fresh()->canListProducts());

        app(OwnerOnboardingService::class)->markOnboardingFeePaid($profile->fresh());
        $this->assertTrue($owner->fresh()->canListProducts());
        $this->app['auth']->forgetGuards();
        $this->withToken($ownerToken)->getJson('/api/owner/onboarding')
            ->assertOk()
            ->assertJson(['can_list_products' => true]);
    }

    public function test_onboarded_owner_can_create_edit_upload_images_block_dates_and_admin_approves(): void
    {
        Storage::fake('public');

        $owner = User::factory()->create(['active_role' => UserRole::OWNER]);
        $owner->assignRole(UserRole::OWNER);
        OwnerProfile::create([
            'user_id' => $owner->id,
            'kyc_status' => KycStatus::APPROVED,
            'onboarding_fee_paid' => true,
            'can_list_products' => true,
        ]);
        $ownerToken = $owner->createToken('mobile')->plainTextToken;

        $category = Category::where('slug', 'cameras-photography')->firstOrFail();

        $this->withToken($ownerToken)->post('/api/owner/products', [
            'title' => 'Canon EOS R5 Kit',
            'category_id' => $category->id,
            'description' => 'Professional 8K mirrorless camera with 24-70mm f/2.8 lens.',
            'specifications' => "Sensor: 45MP\nMount: RF",
            'price_per_day' => 2500,
            'price_per_hour' => 450,
            'security_deposit' => 10000,
            'late_fee_per_day' => 500,
            'quantity' => 3,
            'min_rental_hours' => 4,
            'max_rental_days' => 14,
            'location_address' => 'Koramangala 4th Block',
            'city' => 'Bengaluru',
            'submit_for_approval' => 1,
            'images' => [
                UploadedFile::fake()->image('canon-1.jpg'),
                UploadedFile::fake()->image('canon-2.jpg'),
            ],
        ])->assertCreated();

        $product = Product::where('owner_id', $owner->id)->firstOrFail();
        $this->assertSame(ProductStatus::PENDING_APPROVAL, $product->status);
        $this->assertCount(2, $product->images);
        $this->assertCount(7, $product->availabilities);
        $this->assertSame('45MP', $product->specifications_json['Sensor']);

        // Blocked date management
        $this->withToken($ownerToken)->postJson("/api/owner/products/{$product->id}/blocked-dates", [
            'blocked_start_at' => now()->addDays(5)->toDateTimeString(),
            'blocked_end_at' => now()->addDays(7)->toDateTimeString(),
            'blocked_quantity' => 1,
            'reason' => 'Sensor cleaning',
        ])->assertCreated();
        $this->assertCount(1, $product->fresh()->blockedDates);

        // Policy blocks another owner from editing
        $otherOwner = User::factory()->create(['active_role' => UserRole::OWNER]);
        $otherOwner->assignRole(UserRole::OWNER);
        $otherToken = $otherOwner->createToken('mobile')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->withToken($otherToken)->putJson("/api/owner/products/{$product->id}", [
            'title' => 'Hijacked Title',
        ])->assertForbidden();

        // Admin approves -> visible via mobile catalog API
        $admin = User::where('email', 'admin@rentanything.local')->firstOrFail();
        $this->actingAs($admin)->post("/admin/products/{$product->id}/review", [
            'decision' => 'approve',
        ])->assertRedirect();

        $this->assertSame(ProductStatus::ACTIVE, $product->fresh()->status);
        $this->getJson("/api/products/{$product->slug}")
            ->assertOk()
            ->assertJsonPath('product.title', 'Canon EOS R5 Kit');
    }

    public function test_owner_mobile_api_product_crud(): void
    {
        $owner = User::factory()->create(['active_role' => UserRole::OWNER]);
        $owner->assignRole(UserRole::OWNER);
        OwnerProfile::create([
            'user_id' => $owner->id,
            'kyc_status' => KycStatus::APPROVED,
            'onboarding_fee_paid' => true,
            'can_list_products' => true,
        ]);

        $token = $owner->createToken('mobile')->plainTextToken;
        $category = Category::firstOrFail();

        $res = $this->withToken($token)->postJson('/api/owner/products', [
            'title' => 'MacBook Pro M3 Max',
            'category_id' => $category->id,
            'description' => '16-inch workstation laptop for editing and dev.',
            'price_per_day' => 1800,
            'security_deposit' => 15000,
            'late_fee_per_day' => 400,
            'quantity' => 2,
            'min_rental_hours' => 24,
            'max_rental_days' => 30,
            'location_address' => 'HSR Layout',
            'city' => 'Bengaluru',
        ])->assertCreated();

        $productId = $res->json('product.id');

        $this->withToken($token)->getJson('/api/owner/products')
            ->assertOk()
            ->assertJsonPath('data.0.id', $productId);

        $this->withToken($token)->deleteJson("/api/owner/products/{$productId}")
            ->assertOk();
    }

    public function test_owner_mobile_api_can_edit_product_and_manage_images(): void
    {
        Storage::fake('public');

        $owner = User::factory()->create(['active_role' => UserRole::OWNER]);
        $owner->assignRole(UserRole::OWNER);
        OwnerProfile::create([
            'user_id' => $owner->id,
            'kyc_status' => KycStatus::APPROVED,
            'onboarding_fee_paid' => true,
            'can_list_products' => true,
        ]);

        $token = $owner->createToken('mobile')->plainTextToken;
        $category = Category::firstOrFail();

        $createRes = $this->withToken($token)->post('/api/owner/products', [
            'title' => 'Sony A7 III Camera',
            'category_id' => $category->id,
            'description' => 'Full frame mirrorless body with 28-70mm lens.',
            'price_per_day' => 1200,
            'security_deposit' => 5000,
            'late_fee_per_day' => 300,
            'quantity' => 1,
            'min_rental_hours' => 24,
            'max_rental_days' => 14,
            'location_address' => 'Indiranagar',
            'city' => 'Bengaluru',
            'images' => [
                UploadedFile::fake()->image('cam1.jpg', 200, 200),
                UploadedFile::fake()->image('cam2.jpg', 200, 200),
            ],
        ])->assertCreated();

        $productId = $createRes->json('product.id');
        $firstImageId = $createRes->json('product.images.0.id');
        $secondImageId = $createRes->json('product.images.1.id');
        $this->assertCount(2, $createRes->json('product.images'));

        // Edit product fields, remove the primary image, and upload a replacement image via POST multipart
        $updateRes = $this->withToken($token)->post("/api/owner/products/{$productId}", [
            'title' => 'Sony A7 IV Camera',
            'category_id' => $category->id,
            'description' => 'Updated mirrorless body with 24-70mm GM lens.',
            'price_per_day' => 1500,
            'security_deposit' => 6000,
            'late_fee_per_day' => 350,
            'quantity' => 3,
            'min_rental_hours' => 12,
            'max_rental_days' => 21,
            'location_address' => 'Koramangala',
            'city' => 'Bengaluru',
            'delete_image_ids' => [$firstImageId],
            'images' => [
                UploadedFile::fake()->image('cam3.jpg', 200, 200),
            ],
        ])->assertOk()
            ->assertJsonPath('product.title', 'Sony A7 IV Camera')
            ->assertJsonPath('product.quantity', 3);

        $updatedImages = $updateRes->json('product.images');
        $this->assertCount(2, $updatedImages);
        $remainingIds = collect($updatedImages)->pluck('id')->all();
        $this->assertNotContains($firstImageId, $remainingIds);
        $this->assertContains($secondImageId, $remainingIds);
        $this->assertTrue((bool) collect($updatedImages)->firstWhere('id', $secondImageId)['is_primary']);

        // Delete an individual image directly
        $this->withToken($token)->deleteJson("/api/owner/products/{$productId}/images/{$secondImageId}")
            ->assertOk();

        $this->assertDatabaseMissing('product_images', ['id' => $secondImageId]);
        $this->assertSame(1, Product::findOrFail($productId)->images()->count());
    }
}
