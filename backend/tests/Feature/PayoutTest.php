<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\OwnerPayout;
use App\Models\OwnerProfile;
use App\Models\OwnerWallet;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\PayoutStatusNotification;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PayoutTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_owner_payout_request_admin_process_and_csv_export(): void
    {
        Notification::fake();

        $owner = User::factory()->create(['active_role' => UserRole::OWNER]);
        $owner->assignRole(UserRole::OWNER);
        OwnerProfile::create([
            'user_id' => $owner->id,
            'bank_account_name' => 'Owner Account',
            'bank_account_number_enc' => '987654321098',
            'bank_ifsc' => 'ICIC0001234',
        ]);
        $wallet = OwnerWallet::create([
            'owner_id' => $owner->id,
            'total_earned' => 4500,
            'available_balance' => 4500,
        ]);

        $ownerToken = $owner->createToken('mobile')->plainTextToken;

        // Request ₹3000 payout via Mobile API
        $this->withToken($ownerToken)->postJson('/api/owner/payouts', ['amount' => 3000])
            ->assertCreated();

        $this->assertSame(1500.0, (float) $wallet->fresh()->available_balance);

        // Cannot overdraw remaining ₹1500
        $this->withToken($ownerToken)->postJson('/api/owner/payouts', ['amount' => 2000])
            ->assertStatus(422)->assertJsonValidationErrors('amount');

        $payout = OwnerPayout::where('owner_id', $owner->id)->firstOrFail();
        $this->assertSame('********1098', $payout->bank_snapshot_json['account_number_masked']);

        $admin = User::where('email', 'admin@rentanything.local')->firstOrFail();
        $this->actingAs($admin)->post("/admin/payouts/{$payout->id}/review", [
            'decision' => 'process',
            'gateway_payout_id' => 'rzp_pout_verified_1',
        ])->assertRedirect();

        $this->assertSame('processed', $payout->fresh()->status);
        $this->assertSame(3000.0, (float) $wallet->fresh()->withdrawn_balance);
        Notification::assertSentTo($owner, PayoutStatusNotification::class);

        $this->actingAs($admin)->get('/admin/payouts')->assertOk()->assertSee('rzp_pout_verified_1');
        $this->actingAs($admin)->get('/admin/payouts/export')->assertOk();
    }

    public function test_rejected_payout_restores_available_balance_and_mobile_api_works(): void
    {
        Notification::fake();

        $owner = User::factory()->create(['active_role' => UserRole::OWNER]);
        $owner->assignRole(UserRole::OWNER);
        OwnerProfile::create([
            'user_id' => $owner->id,
            'upi_id' => 'owner@okicici',
        ]);
        $wallet = OwnerWallet::create([
            'owner_id' => $owner->id,
            'total_earned' => 2000,
            'available_balance' => 2000,
        ]);

        $token = $owner->createToken('mobile')->plainTextToken;
        $resp = $this->withToken($token)->postJson('/api/payouts/invalid_ignored', [])->assertStatus(404);
        $created = $this->withToken($token)->postJson('/api/owner/payouts', ['amount' => 1200])
            ->assertCreated();

        $payoutId = $created->json('payout.id');
        $this->assertSame(800.0, (float) $wallet->fresh()->available_balance);

        $this->app['auth']->forgetGuards();
        $admin = User::where('email', 'admin@rentanything.local')->firstOrFail();
        $this->actingAs($admin)->post("/admin/payouts/{$payoutId}/review", [
            'decision' => 'reject',
            'rejection_reason' => 'UPI verification mismatch',
        ])->assertRedirect();

        $this->assertSame(2000.0, (float) $wallet->fresh()->available_balance);
        $this->assertSame('rejected', OwnerPayout::findOrFail($payoutId)->status);
    }

    public function test_razorpayx_auto_payout_creates_contact_fund_account_and_settles_via_webhook(): void
    {
        Notification::fake();

        Setting::setValue('payment', 'razorpay_key_id', 'rzp_test_key', 'string', false);
        Setting::setValue('payment', 'razorpay_key_secret', 'rzp_test_sec', 'secret', false);
        Setting::setValue('payment', 'razorpay_webhook_secret', 'whsec_test_x', 'secret', false);
        Setting::setValue('payment', 'razorpayx_account_number', '2323230041626905', 'string', false);
        Setting::setValue('payment', 'auto_payout_enabled', '1', 'bool', false);

        Http::fake([
            'https://api.razorpay.com/v1/contacts' => Http::response(['id' => 'cont_test_001'], 200),
            'https://api.razorpay.com/v1/fund_accounts' => Http::response(['id' => 'fa_test_001'], 200),
            'https://api.razorpay.com/v1/payouts' => Http::response([
                'id' => 'pout_rzpx_001',
                'status' => 'processing',
            ], 200),
        ]);

        $owner = User::factory()->create(['active_role' => UserRole::OWNER]);
        $owner->assignRole(UserRole::OWNER);
        OwnerProfile::create([
            'user_id' => $owner->id,
            'bank_account_name' => 'Harshal Jain',
            'bank_account_number_enc' => '112233445566',
            'bank_ifsc' => 'HDFC0001234',
        ]);
        $wallet = OwnerWallet::create([
            'owner_id' => $owner->id,
            'total_earned' => 450,
            'total_commission_deducted' => 50,
            'available_balance' => 450,
        ]);

        $token = $owner->createToken('mobile')->plainTextToken;
        $created = $this->withToken($token)->postJson('/api/owner/payouts', ['amount' => 450])
            ->assertCreated();

        $payoutId = $created->json('payout.id');
        $payout = OwnerPayout::findOrFail($payoutId);
        $this->assertSame('razorpayx', $payout->payout_mode);
        $this->assertSame('processing', $payout->status);
        $this->assertSame('pout_rzpx_001', $payout->razorpay_payout_id);
        $this->assertSame(0.0, (float) $wallet->fresh()->available_balance);
        $this->assertSame('cont_test_001', $owner->ownerProfile->fresh()->razorpay_contact_id);
        $this->assertSame('fa_test_001', $owner->ownerProfile->fresh()->razorpay_fund_account_id);

        // Earnings endpoint exposes payout_config + credit/debit direction
        $this->withToken($token)->getJson('/api/owner/earnings')
            ->assertOk()
            ->assertJsonPath('payout_config.razorpayx_enabled', true)
            ->assertJsonPath('payout_config.auto_payout_enabled', true);

        // Signed RazorpayX payout.processed webhook settles withdrawn balance
        $webhookBody = json_encode([
            'event' => 'payout.processed',
            'payload' => [
                'payout' => [
                    'entity' => [
                        'id' => 'pout_rzpx_001',
                        'reference_id' => $payout->payout_reference,
                        'status' => 'processed',
                    ],
                ],
            ],
        ]);
        $whSig = hash_hmac('sha256', $webhookBody, 'whsec_test_x');
        $this->call('POST', '/webhooks/razorpay', [], [], [], [
            'HTTP_X-Razorpay-Signature' => $whSig,
            'CONTENT_TYPE' => 'application/json',
        ], $webhookBody)->assertOk();

        $this->assertSame('processed', $payout->fresh()->status);
        $this->assertSame(450.0, (float) $wallet->fresh()->withdrawn_balance);
        Notification::assertSentTo($owner, PayoutStatusNotification::class);
    }

    public function test_razorpayx_reversed_webhook_restores_wallet_balance(): void
    {
        Notification::fake();

        Setting::setValue('payment', 'razorpay_webhook_secret', 'whsec_test_x', 'secret', false);

        $owner = User::factory()->create(['active_role' => UserRole::OWNER]);
        $owner->assignRole(UserRole::OWNER);
        $wallet = OwnerWallet::create([
            'owner_id' => $owner->id,
            'total_earned' => 450,
            'available_balance' => 0,
        ]);
        $payout = OwnerPayout::create([
            'payout_reference' => 'POUT-REV-001',
            'owner_id' => $owner->id,
            'wallet_id' => $wallet->id,
            'amount' => 450,
            'bank_snapshot_json' => ['upi_id' => 'harshal@upi'],
            'razorpay_payout_id' => 'pout_rev_001',
            'payout_mode' => 'razorpayx',
            'status' => 'processing',
        ]);

        $webhookBody = json_encode([
            'event' => 'payout.reversed',
            'payload' => [
                'payout' => [
                    'entity' => [
                        'id' => 'pout_rev_001',
                        'reference_id' => 'POUT-REV-001',
                        'failure_reason' => 'Beneficiary bank rejected IMPS',
                    ],
                ],
            ],
        ]);
        $whSig = hash_hmac('sha256', $webhookBody, 'whsec_test_x');
        $this->call('POST', '/webhooks/razorpay', [], [], [], [
            'HTTP_X-Razorpay-Signature' => $whSig,
            'CONTENT_TYPE' => 'application/json',
        ], $webhookBody)->assertOk();

        $this->assertSame('failed', $payout->fresh()->status);
        $this->assertSame(450.0, (float) $wallet->fresh()->available_balance);
        Notification::assertSentTo($owner, PayoutStatusNotification::class);
    }
}
