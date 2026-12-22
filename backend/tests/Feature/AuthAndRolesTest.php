<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Mail\ResetPasswordOtpMail;
use App\Mail\SignupOtpMail;
use App\Models\EmailOtp;
use App\Models\User;
use App\Services\OtpService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class AuthAndRolesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_database_seeder_creates_roles_settings_categories_and_admin(): void
    {
        $this->assertDatabaseHas('roles', ['name' => 'admin']);
        $this->assertDatabaseHas('roles', ['name' => 'owner']);
        $this->assertDatabaseHas('roles', ['name' => 'buyer']);
        $this->assertDatabaseHas('settings', ['key' => 'default_commission_rate', 'value' => '10.00']);
        $this->assertDatabaseHas('settings', ['key' => 'owner_registration_fee', 'value' => '999.00']);
        $this->assertDatabaseHas('categories', ['slug' => 'cameras-photography']);
        $this->assertDatabaseHas('users', ['email' => 'admin@rentanything.local']);
    }

    public function test_api_buyer_signup_sends_otp_email_and_verifies_otp_to_issue_token(): void
    {
        Mail::fake();

        $response = $this->postJson('/api/register', [
            'role' => 'buyer',
            'name' => 'Aarav Buyer',
            'email' => 'aarav@example.com',
            'mobile' => '+919876543210',
            'password' => 'StrongPass@123',
            'password_confirmation' => 'StrongPass@123',
        ]);

        $response->assertCreated()
            ->assertJson([
                'otp_required' => true,
                'email_verified' => false,
            ])
            ->assertJsonMissingPath('token');

        $user = User::where('email', 'aarav@example.com')->firstOrFail();
        $this->assertTrue($user->isBuyer());
        $this->assertFalse($user->isOwner());
        $this->assertFalse($user->hasVerifiedEmail());
        $this->assertDatabaseHas('buyer_profiles', ['user_id' => $user->id]);

        $sentOtp = null;
        Mail::assertSent(SignupOtpMail::class, function (SignupOtpMail $mail) use (&$sentOtp, $user): bool {
            $sentOtp = $mail->otpCode;

            return $mail->hasTo($user->email) && strlen($mail->otpCode) === 6;
        });
        $this->assertNotNull($sentOtp);

        // Wrong OTP is rejected and increments attempts
        $this->postJson('/api/email/verify-otp', [
            'email' => 'aarav@example.com',
            'otp' => '000000',
        ])->assertStatus(422);

        $this->assertSame(1, EmailOtp::where('user_id', $user->id)->firstOrFail()->attempts);

        // Valid OTP verifies account and returns Sanctum token
        $verify = $this->postJson('/api/email/verify-otp', [
            'email' => 'aarav@example.com',
            'otp' => $sentOtp,
            'device_name' => 'react-native-ios',
        ])->assertOk()
            ->assertJsonStructure(['token', 'user' => ['id', 'email', 'roles']])
            ->assertJson(['email_verified' => true]);

        $this->assertNotEmpty($verify->json('token'));
        $this->assertTrue($user->fresh()->hasVerifiedEmail());

        // Resend on already verified email responds gracefully
        $this->postJson('/api/email/resend-otp', ['email' => 'aarav@example.com'])
            ->assertOk()
            ->assertJson(['message' => 'Email is already verified.']);
    }

    public function test_expired_otp_and_resend_flow(): void
    {
        Mail::fake();

        $this->postJson('/api/register', [
            'role' => 'buyer',
            'name' => 'Expired Otp User',
            'email' => 'expired@example.com',
            'mobile' => '+919876540001',
            'password' => 'StrongPass@123',
            'password_confirmation' => 'StrongPass@123',
        ])->assertCreated();

        $otpRecord = EmailOtp::where('email', 'expired@example.com')->firstOrFail();
        $otpRecord->update(['expires_at' => now()->subMinute()]);

        $this->postJson('/api/email/verify-otp', [
            'email' => 'expired@example.com',
            'otp' => '123456',
        ])->assertStatus(422);

        $this->postJson('/api/email/resend-otp', [
            'email' => 'expired@example.com',
        ])->assertOk();

        Mail::assertSent(SignupOtpMail::class, 2);
    }

    public function test_duplicate_email_or_mobile_is_rejected(): void
    {
        User::factory()->create([
            'email' => 'dup@example.com',
            'mobile' => '+919111111111',
        ]);

        $this->postJson('/api/register', [
            'name' => 'Duplicate User',
            'email' => 'dup@example.com',
            'mobile' => '+919111111111',
            'password' => 'StrongPass@123',
            'password_confirmation' => 'StrongPass@123',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['email', 'mobile']);
    }

    public function test_buyer_can_become_owner_without_second_account_and_is_gated_until_onboarded(): void
    {
        $buyer = User::factory()->create(['active_role' => UserRole::BUYER]);
        $buyer->assignRole(UserRole::BUYER);
        $token = $buyer->createToken('mobile')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/become-owner', ['business_name' => 'Aarav Rentals'])
            ->assertOk();

        $buyer->refresh();
        $this->assertTrue($buyer->isOwner());
        $this->assertTrue($buyer->isBuyer());
        $this->assertFalse($buyer->canListProducts());
        $this->assertDatabaseHas('owner_wallets', ['owner_id' => $buyer->id]);

        $this->withToken($token)
            ->postJson('/api/owner/products', ['title' => 'Blocked Before Onboarding'])
            ->assertForbidden();
    }

    public function test_role_based_access_control_admin_only_web_and_mobile_only_buyer_owner(): void
    {
        $buyer = User::factory()->create();
        $buyer->assignRole(UserRole::BUYER);

        $this->actingAs($buyer)
            ->get('/admin/dashboard')
            ->assertForbidden();

        $this->post('/logout');
        $this->app['auth']->forgetGuards();

        // Buyer/Owner cannot log in via Web Admin Login
        $this->post('/login', [
            'email' => $buyer->email,
            'password' => 'Password@123',
        ])->assertSessionHasErrors('email');

        // Admin cannot log in via Mobile API
        $admin = User::where('email', 'admin@rentanything.local')->firstOrFail();
        $this->postJson('/api/login', [
            'email' => $admin->email,
            'password' => 'Admin@12345!',
        ])->assertStatus(403);

        // Admin CAN access Web Admin Dashboard
        $this->actingAs($admin)
            ->get('/admin/dashboard')
            ->assertOk();
    }

    public function test_sanctum_api_auth_full_lifecycle(): void
    {
        Mail::fake();

        $reg = $this->postJson('/api/register', [
            'name' => 'Mobile Owner',
            'email' => 'mobile.owner@example.com',
            'mobile' => '+919222222222',
            'password' => 'StrongPass@123',
            'password_confirmation' => 'StrongPass@123',
            'role' => 'owner',
            'device_name' => 'android-pixel',
        ])->assertCreated();

        $userId = $reg->json('user.id');
        $user = User::findOrFail($userId);

        // Seed known OTP and verify via API to get Sanctum token
        EmailOtp::where('user_id', $user->id)->update(['otp_hash' => Hash::make('654321')]);

        $verified = $this->postJson('/api/email/verify-otp', [
            'email' => 'mobile.owner@example.com',
            'otp' => '654321',
            'device_name' => 'android-pixel',
        ])->assertOk()
            ->assertJsonStructure(['token', 'user' => ['id', 'email', 'roles', 'can_list_products']])
            ->assertJson(['email_verified' => true]);

        $token = $verified->json('token');

        // Fetch user & update profile
        $this->withToken($token)
            ->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('user.email', 'mobile.owner@example.com');

        $this->withToken($token)
            ->putJson('/api/profile', [
                'name' => 'Mobile Owner Updated',
                'email' => 'mobile.owner@example.com',
                'mobile' => '+919222222222',
                'city' => 'Bengaluru',
            ])
            ->assertOk()
            ->assertJsonPath('user.name', 'Mobile Owner Updated');

        // Change password
        $this->withToken($token)
            ->postJson('/api/change-password', [
                'current_password' => 'StrongPass@123',
                'password' => 'NewStrongPass@456',
                'password_confirmation' => 'NewStrongPass@456',
            ])
            ->assertOk();

        // Logout & verify token revoked
        $this->withToken($token)
            ->postJson('/api/logout')
            ->assertOk();

        $this->app['auth']->forgetGuards();

        $this->withToken($token)
            ->getJson('/api/user')
            ->assertUnauthorized();

        // Login with new password
        $login = $this->postJson('/api/login', [
            'email' => 'mobile.owner@example.com',
            'password' => 'NewStrongPass@456',
            'platform' => 'android',
        ])->assertOk();

        $this->assertNotEmpty($login->json('token'));

        // Forgot & reset password via 6-digit email OTP
        $this->postJson('/api/forgot-password', ['email' => 'mobile.owner@example.com'])
            ->assertOk();

        $resetToken = Password::broker()->createToken($user->fresh());
        $this->postJson('/api/reset-password', [
            'token' => $resetToken,
            'email' => 'mobile.owner@example.com',
            'password' => 'FinalPass@789',
            'password_confirmation' => 'FinalPass@789',
        ])->assertOk();
    }

    public function test_forgot_and_reset_password_via_email_otp(): void
    {
        Mail::fake();
        $user = User::factory()->create([
            'email' => 'reset.otp@example.com',
            'password' => Hash::make('OldPass@123'),
            'active_role' => UserRole::BUYER,
        ]);
        $user->assignRole(UserRole::BUYER);

        $this->postJson('/api/forgot-password', ['email' => 'reset.otp@example.com'])
            ->assertOk();

        $resetOtp = null;
        Mail::assertSent(ResetPasswordOtpMail::class, function (ResetPasswordOtpMail $mail) use (&$resetOtp): bool {
            $resetOtp = $mail->otpCode;

            return true;
        });
        $this->assertMatchesRegularExpression('/^\d{6}$/', (string) $resetOtp);

        // Wrong OTP fails with field error under otp
        $this->postJson('/api/reset-password', [
            'otp' => '000000',
            'email' => 'reset.otp@example.com',
            'password' => 'FinalPass@789',
            'password_confirmation' => 'FinalPass@789',
        ])->assertStatus(422)->assertJsonValidationErrors('otp');

        // Correct 6-digit OTP resets password and allows login
        $this->postJson('/api/reset-password', [
            'otp' => $resetOtp,
            'email' => 'reset.otp@example.com',
            'password' => 'FinalPass@789',
            'password_confirmation' => 'FinalPass@789',
        ])->assertOk();

        $this->postJson('/api/login', [
            'email' => 'reset.otp@example.com',
            'password' => 'FinalPass@789',
            'platform' => 'android',
        ])->assertOk();
    }

    public function test_blocked_user_cannot_login_or_use_api(): void
    {
        $user = User::factory()->create([
            'email' => 'blocked@example.com',
            'status' => UserStatus::BLOCKED,
        ]);
        $user->assignRole(UserRole::BUYER);

        $this->post('/login', [
            'email' => 'blocked@example.com',
            'password' => 'Password@123',
        ])->assertSessionHasErrors('email');

        $this->postJson('/api/login', [
            'email' => 'blocked@example.com',
            'password' => 'Password@123',
        ])->assertStatus(403);
    }
}
