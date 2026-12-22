<?php

namespace App\Services;

use App\Mail\ResetPasswordOtpMail;
use App\Mail\SignupOtpMail;
use App\Models\EmailOtp;
use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

class OtpService
{
    private const MAX_ATTEMPTS = 5;

    private const EXPIRES_MINUTES = 10;

    public function sendSignupOtp(User $user): string
    {
        $otpCode = $this->issueOtp($user);
        Mail::to($user->email)->send(new SignupOtpMail($user, $otpCode, self::EXPIRES_MINUTES));

        return $otpCode;
    }

    public function sendPasswordResetOtp(User $user): string
    {
        $otpCode = $this->issueOtp($user);
        Mail::to($user->email)->send(new ResetPasswordOtpMail($user, $otpCode, self::EXPIRES_MINUTES));

        return $otpCode;
    }

    public function verifyOtp(string $email, string $otpCode): User
    {
        $record = $this->validateOtpRecord($email, $otpCode, 'otp');

        return DB::transaction(function () use ($record): User {
            $record->update(['verified_at' => now()]);
            $user = $record->user;

            if (! $user->hasVerifiedEmail()) {
                $user->markEmailAsVerified();
                event(new Verified($user));
            }

            return $user->fresh(['roles', 'buyerProfile', 'ownerProfile']);
        });
    }

    public function verifyPasswordResetOtp(string $email, string $otpCode): User
    {
        $record = $this->validateOtpRecord($email, $otpCode, 'otp');

        return DB::transaction(function () use ($record): User {
            $record->update(['verified_at' => now()]);

            return $record->user->fresh(['roles', 'buyerProfile', 'ownerProfile']);
        });
    }

    private function issueOtp(User $user): string
    {
        $otpCode = (string) random_int(100000, 999999);

        DB::transaction(function () use ($user, $otpCode): void {
            EmailOtp::where('user_id', $user->id)
                ->whereNull('verified_at')
                ->delete();

            EmailOtp::create([
                'user_id' => $user->id,
                'email' => strtolower($user->email),
                'otp_hash' => Hash::make($otpCode),
                'expires_at' => now()->addMinutes(self::EXPIRES_MINUTES),
                'attempts' => 0,
            ]);
        });

        return $otpCode;
    }

    private function validateOtpRecord(string $email, string $otpCode, string $errorField): EmailOtp
    {
        $normalizedEmail = strtolower(trim($email));

        /** @var EmailOtp|null $record */
        $record = EmailOtp::where('email', $normalizedEmail)
            ->whereNull('verified_at')
            ->latest('id')
            ->first();

        if (! $record) {
            throw ValidationException::withMessages([
                $errorField => ['No active verification OTP found. Please request a new OTP.'],
            ]);
        }

        if ($record->expires_at->isPast()) {
            throw ValidationException::withMessages([
                $errorField => ['Your OTP has expired. Please request a new code.'],
            ]);
        }

        if ($record->attempts >= self::MAX_ATTEMPTS) {
            throw ValidationException::withMessages([
                $errorField => ['Too many invalid OTP attempts. Please request a new code.'],
            ]);
        }

        if (! Hash::check(trim($otpCode), $record->otp_hash)) {
            $record->increment('attempts');

            throw ValidationException::withMessages([
                $errorField => ['Invalid verification OTP. Please try again.'],
            ]);
        }

        return $record;
    }
}
