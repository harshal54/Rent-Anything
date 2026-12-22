<?php

namespace App\Services;

use App\Enums\KycStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\ActivityLog;
use App\Models\BuyerProfile;
use App\Models\OwnerProfile;
use App\Models\OwnerWallet;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AuthService
{
    public function __construct(private readonly OtpService $otpService) {}

    /**
     * Register a new buyer or owner account and send a 6-digit email verification OTP.
     *
     * @param  array<string, mixed>  $data
     */
    public function register(array $data): User
    {
        $user = DB::transaction(function () use ($data): User {
            $selectedRole = UserRole::tryFrom((string) ($data['role'] ?? 'buyer')) ?? UserRole::BUYER;
            if ($selectedRole === UserRole::ADMIN) {
                $selectedRole = UserRole::BUYER;
            }

            $user = User::create([
                'name' => $data['name'],
                'email' => strtolower(trim((string) $data['email'])),
                'mobile' => trim((string) $data['mobile']),
                'password' => $data['password'],
                'status' => UserStatus::ACTIVE,
                'active_role' => $selectedRole,
            ]);

            $user->assignRole(UserRole::BUYER);
            BuyerProfile::create(['user_id' => $user->id]);

            if ($selectedRole === UserRole::OWNER) {
                $this->provisionOwnerRecords($user, $data['business_name'] ?? null);
            }

            ActivityLog::create([
                'user_id' => $user->id,
                'action' => 'user.registered',
                'subject_type' => User::class,
                'subject_id' => $user->id,
                'properties_json' => ['role' => $selectedRole->value],
                'created_at' => now(),
            ]);

            return $user->load(['roles', 'buyerProfile', 'ownerProfile']);
        });

        $this->otpService->sendSignupOtp($user);

        return $user;
    }

    /**
     * Allow an existing buyer to apply for owner access on the same account.
     */
    public function enableOwnerAccess(User $user, ?string $businessName = null): User
    {
        return DB::transaction(function () use ($user, $businessName): User {
            $this->provisionOwnerRecords($user, $businessName);
            $user->update(['active_role' => UserRole::OWNER]);

            ActivityLog::create([
                'user_id' => $user->id,
                'action' => 'user.owner_access_requested',
                'subject_type' => User::class,
                'subject_id' => $user->id,
                'created_at' => now(),
            ]);

            return $user->fresh(['roles', 'buyerProfile', 'ownerProfile']);
        });
    }

    public function updatePassword(User $user, string $newPassword): void
    {
        $user->update([
            'password' => Hash::make($newPassword),
        ]);
    }

    private function provisionOwnerRecords(User $user, ?string $businessName = null): void
    {
        $user->assignRole(UserRole::OWNER);

        OwnerProfile::firstOrCreate(
            ['user_id' => $user->id],
            [
                'business_name' => $businessName,
                'kyc_status' => KycStatus::UNSUBMITTED,
                'onboarding_fee_paid' => false,
                'can_list_products' => false,
            ]
        );

        OwnerWallet::firstOrCreate(['owner_id' => $user->id]);
    }
}
