<?php

namespace App\Services;

use App\Enums\KycStatus;
use App\Models\ActivityLog;
use App\Models\OwnerProfile;
use App\Models\OwnerVerification;
use App\Models\OwnerWallet;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

class OwnerOnboardingService
{
    public function submitVerification(
        User $owner,
        string $documentType,
        string $documentNumber,
        UploadedFile $frontFile,
        ?UploadedFile $backFile = null
    ): OwnerVerification {
        return DB::transaction(function () use ($owner, $documentType, $documentNumber, $frontFile, $backFile): OwnerVerification {
            $disk = config('filesystems.default', 'local');
            $frontPath = $frontFile->store("kyc/{$owner->id}", $disk);
            $backPath = $backFile ? $backFile->store("kyc/{$owner->id}", $disk) : null;

            $masked = strlen($documentNumber) > 4
                ? str_repeat('*', strlen($documentNumber) - 4).substr($documentNumber, -4)
                : $documentNumber;

            $verification = OwnerVerification::create([
                'user_id' => $owner->id,
                'document_type' => $documentType,
                'document_number_masked' => $masked,
                'front_file_path' => $frontPath,
                'back_file_path' => $backPath,
                'status' => 'pending',
            ]);

            $profile = OwnerProfile::firstOrCreate(['user_id' => $owner->id]);
            $profile->update(['kyc_status' => KycStatus::PENDING]);
            OwnerWallet::firstOrCreate(['owner_id' => $owner->id]);

            ActivityLog::create([
                'user_id' => $owner->id,
                'action' => 'owner.kyc_submitted',
                'subject_type' => OwnerVerification::class,
                'subject_id' => $verification->id,
                'created_at' => now(),
            ]);

            return $verification;
        });
    }

    public function reviewVerification(OwnerVerification $verification, User $admin, bool $approve, ?string $reason = null): OwnerVerification
    {
        return DB::transaction(function () use ($verification, $admin, $approve, $reason): OwnerVerification {
            $verification->update([
                'status' => $approve ? 'approved' : 'rejected',
                'rejection_reason' => $approve ? null : $reason,
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
            ]);

            $profile = OwnerProfile::firstOrCreate(['user_id' => $verification->user_id]);
            $profile->kyc_status = $approve ? KycStatus::APPROVED : KycStatus::REJECTED;
            if ($approve) {
                $profile->approved_at = now();
            }
            $profile->save();

            $this->recomputeListingPermission($profile);

            ActivityLog::create([
                'user_id' => $admin->id,
                'action' => $approve ? 'admin.owner_kyc_approved' : 'admin.owner_kyc_rejected',
                'subject_type' => User::class,
                'subject_id' => $verification->user_id,
                'properties_json' => ['reason' => $reason],
                'created_at' => now(),
            ]);

            return $verification->fresh();
        });
    }

    public function markOnboardingFeePaid(OwnerProfile $profile): OwnerProfile
    {
        $profile->onboarding_fee_paid = true;
        $profile->save();

        return $this->recomputeListingPermission($profile);
    }

    public function suspendOwner(User $owner, User $admin, ?string $reason = null): OwnerProfile
    {
        return DB::transaction(function () use ($owner, $admin, $reason): OwnerProfile {
            $profile = OwnerProfile::firstOrCreate(['user_id' => $owner->id]);
            $profile->update([
                'kyc_status' => KycStatus::SUSPENDED,
                'can_list_products' => false,
            ]);

            ActivityLog::create([
                'user_id' => $admin->id,
                'action' => 'admin.owner_suspended',
                'subject_type' => User::class,
                'subject_id' => $owner->id,
                'properties_json' => ['reason' => $reason],
                'created_at' => now(),
            ]);

            return $profile->fresh();
        });
    }

    public function recomputeListingPermission(OwnerProfile $profile): OwnerProfile
    {
        $requireVerification = (bool) Setting::getValue('require_owner_verification', true);
        $kycOk = ! $requireVerification || $profile->kyc_status === KycStatus::APPROVED;
        $canList = $kycOk && (bool) $profile->onboarding_fee_paid && $profile->kyc_status !== KycStatus::SUSPENDED;

        $profile->update(['can_list_products' => $canList]);

        return $profile->fresh();
    }
}
