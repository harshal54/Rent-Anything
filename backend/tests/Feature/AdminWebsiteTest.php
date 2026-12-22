<?php

namespace Tests\Feature;

use App\Enums\ProductStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Category;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminWebsiteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_web_routes_serve_admin_panel_only_and_catalog_served_via_api(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole(UserRole::OWNER);
        $category = Category::where('slug', 'cameras-photography')->firstOrFail();

        Product::create([
            'owner_id' => $owner->id,
            'category_id' => $category->id,
            'title' => 'Sony Alpha A7 IV',
            'slug' => 'sony-alpha-a7-iv',
            'description' => 'Full-frame mirrorless camera kit.',
            'price_per_day' => 1500,
            'security_deposit' => 5000,
            'late_fee_per_day' => 300,
            'quantity' => 2,
            'location_address' => 'Indiranagar',
            'city' => 'Bengaluru',
            'status' => ProductStatus::ACTIVE,
        ]);

        Product::create([
            'owner_id' => $owner->id,
            'category_id' => $category->id,
            'title' => 'Draft Hidden Lens',
            'slug' => 'draft-hidden-lens',
            'description' => 'Should not appear publicly.',
            'price_per_day' => 400,
            'security_deposit' => 1000,
            'late_fee_per_day' => 100,
            'quantity' => 1,
            'location_address' => 'MG Road',
            'city' => 'Bengaluru',
            'status' => ProductStatus::DRAFT,
        ]);

        $this->get('/')->assertRedirect('/login');
        $this->get('/login')->assertOk()->assertSee('Admin Sign In');
        $this->get('/forgot-password')->assertOk();
        $this->get('/browse')->assertNotFound();

        $this->getJson('/api/products?q=Sony')
            ->assertOk()
            ->assertSee('Sony Alpha A7 IV')
            ->assertDontSee('Draft Hidden Lens');

        $this->getJson('/api/products/sony-alpha-a7-iv')
            ->assertOk()
            ->assertJsonPath('product.title', 'Sony Alpha A7 IV');
    }

    public function test_buyer_and_owner_mobile_api_profiles_and_support_tickets(): void
    {
        $buyer = User::factory()->create(['active_role' => UserRole::BUYER]);
        $buyer->assignRole(UserRole::BUYER);
        $buyerToken = $buyer->createToken('mobile')->plainTextToken;

        $this->withToken($buyerToken)->getJson('/api/bookings')->assertOk();
        $this->withToken($buyerToken)->getJson('/api/notifications')->assertOk();

        $this->withToken($buyerToken)->putJson('/api/profile', [
            'name' => 'Updated Buyer Name',
            'email' => $buyer->email,
            'mobile' => $buyer->mobile,
            'city' => 'Mumbai',
        ])->assertOk();

        $this->assertDatabaseHas('buyer_profiles', ['user_id' => $buyer->id, 'city' => 'Mumbai']);

        Storage::fake('public');
        $avatarRes = $this->withToken($buyerToken)->post('/api/profile/avatar', [
            'avatar' => UploadedFile::fake()->image('buyer-avatar.jpg'),
        ])->assertOk();
        $this->assertNotEmpty($avatarRes->json('user.avatar_path'));
        Storage::disk('public')->assertExists($avatarRes->json('user.avatar_path'));

        $this->withToken($buyerToken)->postJson('/api/support-tickets', [
            'subject' => 'Need pickup help',
            'priority' => 'high',
            'message' => 'Please confirm pickup window for my upcoming booking.',
        ])->assertCreated();

        $this->assertDatabaseHas('support_tickets', ['user_id' => $buyer->id, 'subject' => 'Need pickup help']);

        $owner = User::factory()->create(['active_role' => UserRole::OWNER]);
        $owner->assignRole(UserRole::BUYER);
        $owner->assignRole(UserRole::OWNER);
        $ownerToken = $owner->createToken('mobile')->plainTextToken;

        $this->app['auth']->forgetGuards();
        $this->withToken($ownerToken)->getJson('/api/owner/products')->assertOk();
        $this->withToken($ownerToken)->getJson('/api/owner/bookings')->assertOk();
        $this->withToken($ownerToken)->getJson('/api/owner/earnings')->assertOk();

        $this->withToken($ownerToken)->putJson('/api/owner/profile', [
            'business_name' => 'Studio Gear Co',
            'city' => 'Delhi',
            'bank_account_name' => 'Studio Gear Co',
            'bank_account_number' => '123456789012',
            'bank_ifsc' => 'HDFC0001234',
        ])->assertOk();

        $this->assertDatabaseHas('owner_profiles', [
            'user_id' => $owner->id,
            'business_name' => 'Studio Gear Co',
            'bank_ifsc' => 'HDFC0001234',
        ]);

        $ownerAvatar = $this->withToken($ownerToken)->post('/api/profile/avatar', [
            'avatar' => UploadedFile::fake()->image('owner-avatar.jpg'),
        ])->assertOk();
        $this->assertNotEmpty($ownerAvatar->json('user.avatar_path'));
        Storage::disk('public')->assertExists($ownerAvatar->json('user.avatar_path'));
    }

    public function test_admin_dashboard_user_moderation_categories_and_settings_crud(): void
    {
        $admin = User::where('email', 'admin@rentanything.local')->firstOrFail();
        $target = User::factory()->create(['status' => UserStatus::ACTIVE]);
        $target->assignRole(UserRole::BUYER);

        $this->actingAs($admin)->get('/admin/dashboard')->assertOk()->assertSee('Monthly Booking Volume');
        $this->actingAs($admin)->get('/admin/users')->assertOk();

        $this->actingAs($admin)->patch("/admin/users/{$target->id}/status", [
            'status' => 'suspended',
        ])->assertRedirect();

        $this->assertSame(UserStatus::SUSPENDED, $target->fresh()->status);

        $this->actingAs($admin)->post('/admin/categories', [
            'name' => 'Musical Instruments',
            'sort_order' => 15,
        ])->assertRedirect();

        $category = Category::where('slug', 'musical-instruments')->firstOrFail();

        $this->actingAs($admin)->post('/admin/subcategories', [
            'category_id' => $category->id,
            'name' => 'Acoustic Guitars',
        ])->assertRedirect();

        $this->assertDatabaseHas('subcategories', ['category_id' => $category->id, 'slug' => 'acoustic-guitars']);

        $this->actingAs($admin)->put('/admin/settings', [
            'settings' => [
                'default_commission_rate' => '12.50',
                'razorpay_key_secret' => 'rzp_test_secret_123',
            ],
        ])->assertRedirect();

        $this->assertSame(12.5, (float) Setting::getValue('default_commission_rate'));
        $this->assertSame('rzp_test_secret_123', Setting::getValue('razorpay_key_secret'));

        $this->actingAs($admin)->get('/admin/roles')->assertOk()->assertSee('Roles & Permissions');
        $this->actingAs($admin)->get('/admin/notifications')->assertOk()->assertSee('Admin Notifications');
        $this->actingAs($admin)->get('/admin/profile')->assertOk()->assertSee('Administrator Details');
        $this->actingAs($admin)->put('/admin/profile', [
            'name' => 'Chief Admin',
            'email' => $admin->email,
            'mobile' => $admin->mobile,
        ])->assertRedirect();
        $this->assertSame('Chief Admin', $admin->fresh()->name);
    }
}
