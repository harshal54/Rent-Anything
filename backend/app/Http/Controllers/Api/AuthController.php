<?php

namespace App\Http\Controllers\Api;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Http\Requests\Auth\UpdateProfileRequest;
use App\Models\ActivityLog;
use App\Models\BuyerProfile;
use App\Models\SupportTicket;
use App\Models\User;
use App\Services\AuthService;
use App\Services\OtpService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function __construct(
        private readonly AuthService $authService,
        private readonly OtpService $otpService,
    ) {}

    public function register(RegisterRequest $request): JsonResponse
    {
        $user = $this->authService->register($request->validated());

        return response()->json([
            'message' => 'Registration successful. A 6-digit verification OTP has been sent to your email.',
            'otp_required' => true,
            'expires_in_seconds' => 600,
            'email' => $user->email,
            'user' => $this->formatUser($user),
            'email_verified' => false,
        ], 201);
    }

    public function verifyOtp(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'otp' => ['required', 'string', 'digits:6'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $user = $this->otpService->verifyOtp($validated['email'], $validated['otp']);

        if ($user->isAdmin()) {
            return response()->json([
                'message' => 'Admin accounts must sign in via the Web Admin Panel.',
            ], 403);
        }

        $user->update(['last_login_at' => now()]);
        $token = $user->createToken($validated['device_name'] ?? 'react-native-app')->plainTextToken;

        ActivityLog::create([
            'user_id' => $user->id,
            'action' => 'user.otp_verified',
            'subject_type' => User::class,
            'subject_id' => $user->id,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'created_at' => now(),
        ]);

        return response()->json([
            'message' => 'Email verified successfully.',
            'user' => $this->formatUser($user),
            'token' => $token,
            'email_verified' => true,
        ]);
    }

    public function resendOtp(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
        ]);

        $user = User::where('email', strtolower(trim($validated['email'])))->first();
        if (! $user) {
            return response()->json(['message' => 'No account found with that email address.'], 404);
        }

        if ($user->hasVerifiedEmail()) {
            return response()->json(['message' => 'Email is already verified.']);
        }

        $this->otpService->sendSignupOtp($user);

        return response()->json([
            'message' => 'A new 6-digit verification OTP has been sent to your email.',
            'expires_in_seconds' => 600,
        ]);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $user = User::with(['roles', 'buyerProfile', 'ownerProfile'])
            ->where('email', strtolower(trim($request->string('email')->toString())))
            ->first();

        if (! $user || ! Hash::check($request->string('password')->toString(), $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['The provided credentials are incorrect.'],
            ]);
        }

        if ($user->isAdmin()) {
            return response()->json([
                'message' => 'Admin access is restricted to the Web Admin Panel.',
            ], 403);
        }

        if (! $user->isActive()) {
            return response()->json([
                'message' => 'Your account is '.$user->status->value.'. Please contact support.',
            ], 403);
        }

        if (! $user->hasVerifiedEmail()) {
            $this->otpService->sendSignupOtp($user);

            return response()->json([
                'message' => 'Email verification required. A 6-digit OTP has been sent to your email.',
                'otp_required' => true,
                'email' => $user->email,
            ], 403);
        }

        $user->update(['last_login_at' => now()]);

        $deviceName = $request->string('device_name')->toString() ?: ($request->string('platform')->toString() ?: 'react-native-app');
        $token = $user->createToken($deviceName)->plainTextToken;

        ActivityLog::create([
            'user_id' => $user->id,
            'action' => 'user.api_login',
            'subject_type' => User::class,
            'subject_id' => $user->id,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'created_at' => now(),
        ]);

        return response()->json([
            'message' => 'Login successful.',
            'user' => $this->formatUser($user),
            'token' => $token,
            'email_verified' => true,
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()?->currentAccessToken()?->delete();

        return response()->json(['message' => 'Logged out successfully.']);
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        $validated = $request->validate(['email' => ['required', 'email']]);
        $email = strtolower(trim((string) $validated['email']));

        $user = User::whereRaw('LOWER(email) = ?', [$email])->first();
        if (! $user) {
            return response()->json([
                'message' => 'No account was found with this email address.',
                'errors' => ['email' => ['No account was found with this email address.']],
            ], 422);
        }

        $this->otpService->sendPasswordResetOtp($user);

        return response()->json([
            'message' => 'We have sent a 6-digit password reset OTP to your email.',
        ]);
    }

    public function resetPassword(ResetPasswordRequest $request): JsonResponse
    {
        $code = trim((string) ($request->input('otp') ?: $request->input('token')));

        if (preg_match('/^\d{6}$/', $code) === 1) {
            $user = $this->otpService->verifyPasswordResetOtp((string) $request->input('email'), $code);
            $this->authService->updatePassword($user, (string) $request->input('password'));
            $user->tokens()->delete();

            return response()->json(['message' => 'Your password has been reset successfully.']);
        }

        $status = Password::broker()->reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password): void {
                $this->authService->updatePassword($user, $password);
                $user->tokens()->delete();
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            return response()->json(['message' => __($status)], 422);
        }

        return response()->json(['message' => __($status)]);
    }

    public function user(Request $request): JsonResponse
    {
        $user = $request->user()->load(['roles', 'buyerProfile', 'ownerProfile']);

        return response()->json(['user' => $this->formatUser($user)]);
    }

    public function updateProfile(UpdateProfileRequest $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validated();

        $emailChanged = strtolower($validated['email']) !== strtolower($user->email);

        $user->fill([
            'name' => $validated['name'],
            'email' => strtolower($validated['email']),
            'mobile' => $validated['mobile'],
        ]);

        if ($emailChanged) {
            $user->email_verified_at = null;
        }

        if ($request->hasFile('avatar')) {
            $disk = config('filesystems.public_disk', 'public');
            if ($user->avatar_path) {
                Storage::disk($disk)->delete($user->avatar_path);
            }
            $user->avatar_path = $request->file('avatar')->store("avatars/{$user->id}", $disk);
        }

        $user->save();

        if ($user->isBuyer() || $user->buyerProfile) {
            BuyerProfile::firstOrCreate(['user_id' => $user->id])->update([
                'default_address' => $validated['default_address'] ?? $user->buyerProfile?->default_address,
                'city' => $validated['city'] ?? $user->buyerProfile?->city,
                'state' => $validated['state'] ?? $user->buyerProfile?->state,
                'country' => $validated['country'] ?? $user->buyerProfile?->country,
                'postal_code' => $validated['postal_code'] ?? $user->buyerProfile?->postal_code,
            ]);
        }

        if ($emailChanged) {
            $this->otpService->sendSignupOtp($user);
        }

        return response()->json([
            'message' => $emailChanged ? 'Profile updated. Verify your new email via the OTP sent to your inbox.' : 'Profile updated successfully.',
            'otp_required' => $emailChanged,
            'user' => $this->formatUser($user->fresh(['roles', 'buyerProfile', 'ownerProfile'])),
        ]);
    }

    public function uploadAvatar(Request $request): JsonResponse
    {
        $request->validate([
            'avatar' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ]);

        $user = $request->user();
        $disk = config('filesystems.public_disk', 'public');
        if ($user->avatar_path) {
            Storage::disk($disk)->delete($user->avatar_path);
        }

        $path = $request->file('avatar')->store("avatars/{$user->id}", $disk);
        $user->update(['avatar_path' => $path]);

        return response()->json([
            'message' => 'Profile picture updated successfully.',
            'user' => $this->formatUser($user->fresh(['roles', 'buyerProfile', 'ownerProfile'])),
        ]);
    }

    public function changePassword(ChangePasswordRequest $request): JsonResponse
    {
        $this->authService->updatePassword($request->user(), $request->string('password')->toString());

        return response()->json(['message' => 'Password changed successfully.']);
    }

    public function becomeOwner(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'business_name' => ['nullable', 'string', 'max:150'],
        ]);

        $user = $this->authService->enableOwnerAccess($request->user(), $validated['business_name'] ?? null);

        return response()->json([
            'message' => 'Owner onboarding activated. Complete KYC and registration fee to start listing.',
            'user' => $this->formatUser($user),
        ]);
    }

    public function switchRole(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'role' => ['required', Rule::in(['buyer', 'owner'])],
        ]);

        $user = $request->user();
        if (! $user->hasRole($validated['role'])) {
            return response()->json(['message' => 'You do not have the requested role.'], 403);
        }

        $user->update(['active_role' => UserRole::from($validated['role'])]);

        return response()->json([
            'message' => 'Active role switched.',
            'user' => $this->formatUser($user->fresh(['roles', 'buyerProfile', 'ownerProfile'])),
        ]);
    }

    public function notifications(Request $request): JsonResponse
    {
        return response()->json($request->user()->notifications()->paginate(20));
    }

    public function markNotificationsRead(Request $request): JsonResponse
    {
        $request->user()->unreadNotifications->markAsRead();

        return response()->json(['message' => 'Notifications marked as read.']);
    }

    public function addAddress(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'label' => ['required', 'string', 'max:60'],
            'address' => ['required', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:100'],
            'postal_code' => ['required', 'string', 'max:20'],
        ]);

        $profile = BuyerProfile::firstOrCreate(['user_id' => $request->user()->id]);
        $addresses = $profile->saved_addresses_json ?? [];
        $addresses[] = $validated;
        $profile->update(['saved_addresses_json' => $addresses]);

        return response()->json([
            'message' => 'Address saved.',
            'saved_addresses' => $addresses,
        ], 201);
    }

    public function createSupportTicket(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'subject' => ['required', 'string', 'max:150'],
            'priority' => ['nullable', Rule::in(['low', 'medium', 'high'])],
            'message' => ['required', 'string', 'min:5', 'max:2000'],
        ]);

        $ticket = SupportTicket::create([
            'ticket_number' => 'TKT-'.now()->format('Ymd').'-'.strtoupper(Str::random(5)),
            'user_id' => $request->user()->id,
            'subject' => $validated['subject'],
            'priority' => $validated['priority'] ?? 'medium',
            'message' => $validated['message'],
            'status' => 'open',
        ]);

        return response()->json([
            'message' => 'Support ticket submitted.',
            'ticket' => $ticket,
        ], 201);
    }

    /**
     * @return array<string, mixed>
     */
    private function formatUser(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'mobile' => $user->mobile,
            'avatar_path' => $user->avatar_path,
            'status' => $user->status->value,
            'active_role' => $user->active_role->value,
            'roles' => $user->roles->pluck('name')->values()->all(),
            'email_verified_at' => $user->email_verified_at?->toIso8601String(),
            'can_list_products' => $user->canListProducts(),
            'buyer_profile' => $user->buyerProfile,
            'owner_profile' => $user->ownerProfile,
        ];
    }
}
