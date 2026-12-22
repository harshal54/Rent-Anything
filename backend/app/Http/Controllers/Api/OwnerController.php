<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Owner\StoreProductRequest;
use App\Http\Requests\Owner\SubmitKycRequest;
use App\Http\Requests\Owner\UpdateProductRequest;
use App\Models\OwnerProfile;
use App\Models\Product;
use App\Models\ProductBlockedDate;
use App\Models\ProductImage;
use App\Models\Setting;
use App\Services\OwnerOnboardingService;
use App\Services\PayoutService;
use App\Services\ProductService;
use App\Services\RazorpayService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OwnerController extends Controller
{
    use AuthorizesRequests;

    public function __construct(
        private readonly OwnerOnboardingService $onboardingService,
        private readonly ProductService $productService,
        private readonly PayoutService $payoutService,
    ) {}

    public function onboardingStatus(Request $request): JsonResponse
    {
        $user = $request->user()->load(['ownerProfile', 'ownerVerifications' => fn ($q) => $q->latest()]);
        $profile = OwnerProfile::firstOrCreate(['user_id' => $user->id]);

        return response()->json([
            'profile' => $profile,
            'verifications' => $user->ownerVerifications,
            'registration_fee' => (float) Setting::getValue('owner_registration_fee', 999.00),
            'can_list_products' => $user->canListProducts(),
        ]);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'business_name' => ['nullable', 'string', 'max:150'],
            'address' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:100'],
            'country' => ['nullable', 'string', 'max:100'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'bank_account_name' => ['nullable', 'string', 'max:150'],
            'bank_account_number' => ['nullable', 'string', 'max:40'],
            'bank_ifsc' => ['nullable', 'string', 'max:30'],
            'upi_id' => ['nullable', 'string', 'max:100'],
        ]);

        $profile = OwnerProfile::firstOrCreate(['user_id' => $request->user()->id]);
        $profile->refresh();

        $bankOrUpiChanged =
            (array_key_exists('bank_account_number', $validated) && $validated['bank_account_number'] !== $profile->bank_account_number_enc) ||
            (array_key_exists('bank_ifsc', $validated) && $validated['bank_ifsc'] !== $profile->bank_ifsc) ||
            (array_key_exists('bank_account_name', $validated) && $validated['bank_account_name'] !== $profile->bank_account_name) ||
            (array_key_exists('upi_id', $validated) && $validated['upi_id'] !== $profile->upi_id);

        $profile->update([
            'business_name' => $validated['business_name'] ?? $profile->business_name,
            'address_line' => $validated['address'] ?? $profile->address_line,
            'city' => $validated['city'] ?? $profile->city,
            'state' => $validated['state'] ?? $profile->state,
            'country' => $validated['country'] ?? ($profile->country ?: 'India'),
            'postal_code' => $validated['postal_code'] ?? $profile->postal_code,
            'bank_account_name' => $validated['bank_account_name'] ?? $profile->bank_account_name,
            'bank_account_number_enc' => $validated['bank_account_number'] ?? $profile->bank_account_number_enc,
            'bank_ifsc' => $validated['bank_ifsc'] ?? $profile->bank_ifsc,
            'upi_id' => $validated['upi_id'] ?? $profile->upi_id,
            'razorpay_fund_account_id' => $bankOrUpiChanged ? null : $profile->razorpay_fund_account_id,
        ]);

        return response()->json([
            'message' => 'Owner profile and payout details updated.',
            'profile' => $profile->fresh(),
        ]);
    }

    public function submitKyc(SubmitKycRequest $request): JsonResponse
    {
        $verification = $this->onboardingService->submitVerification(
            $request->user(),
            $request->string('document_type')->toString(),
            $request->string('document_number')->toString(),
            $request->file('front_file'),
            $request->file('back_file')
        );

        return response()->json([
            'message' => 'KYC submitted for review.',
            'verification' => $verification,
        ], 201);
    }

    public function products(Request $request): JsonResponse
    {
        $products = Product::where('owner_id', $request->user()->id)
            ->with(['category', 'subcategory', 'images', 'availabilities', 'blockedDates'])
            ->latest()
            ->paginate(15);

        return response()->json($products);
    }

    public function storeProduct(StoreProductRequest $request): JsonResponse
    {
        $this->authorize('create', Product::class);

        $product = $this->productService->create(
            $request->user(),
            $request->validated(),
            $request->file('images', [])
        );

        return response()->json([
            'message' => 'Product created.',
            'product' => $product,
        ], 201);
    }

    public function updateProduct(UpdateProductRequest $request, Product $product): JsonResponse
    {
        $this->authorize('update', $product);

        $updated = $this->productService->update(
            $product,
            $request->validated(),
            $request->file('images', [])
        );

        return response()->json([
            'message' => 'Product updated.',
            'product' => $updated,
        ]);
    }

    public function destroyProduct(Product $product): JsonResponse
    {
        $this->authorize('delete', $product);
        $product->delete();

        return response()->json(['message' => 'Product deleted.']);
    }

    public function destroyProductImage(Product $product, ProductImage $image): JsonResponse
    {
        $this->authorize('update', $product);

        if ((int) $image->product_id !== (int) $product->id) {
            return response()->json(['message' => 'Image does not belong to this product.'], 404);
        }

        $this->productService->deleteImage($image);

        return response()->json([
            'message' => 'Image removed.',
            'product' => $product->fresh(['images', 'category', 'subcategory']),
        ]);
    }

    public function blockDates(Request $request, Product $product): JsonResponse
    {
        $this->authorize('update', $product);

        $validated = $request->validate([
            'blocked_start_at' => ['required', 'date'],
            'blocked_end_at' => ['required', 'date', 'after:blocked_start_at'],
            'blocked_quantity' => ['required', 'integer', 'min:1', 'max:'.$product->quantity],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $blocked = ProductBlockedDate::create([
            'product_id' => $product->id,
            'blocked_start_at' => $validated['blocked_start_at'],
            'blocked_end_at' => $validated['blocked_end_at'],
            'blocked_quantity' => $validated['blocked_quantity'],
            'reason' => $validated['reason'] ?? 'Owner unavailable',
        ]);

        return response()->json([
            'message' => 'Dates blocked.',
            'blocked_date' => $blocked,
        ], 201);
    }

    public function earnings(Request $request, RazorpayService $razorpay): JsonResponse
    {
        $owner = $request->user();
        $wallet = \App\Models\OwnerWallet::firstOrCreate(['owner_id' => $owner->id]);
        $profile = OwnerProfile::firstOrCreate(['user_id' => $owner->id]);

        $transactions = $wallet->transactions()->latest('created_at')->limit(30)->get()->map(function ($t): array {
            return [
                'id' => $t->id,
                'type' => $t->type,
                'direction' => (float) $t->amount >= 0 ? 'credit' : 'debit',
                'amount' => $t->amount,
                'balance_after' => $t->balance_after,
                'description' => $t->description,
                'created_at' => $t->created_at?->toIso8601String(),
            ];
        });

        $payouts = \App\Models\OwnerPayout::where('owner_id', $owner->id)->latest()->limit(20)->get();

        $hasBank = $profile->bank_account_name && $profile->bank_ifsc && $profile->bank_account_number_enc;
        $hasUpi = ! empty($profile->upi_id);
        $acct = (string) ($profile->bank_account_number_enc ?? '');
        $masked = strlen($acct) > 4 ? str_repeat('*', strlen($acct) - 4).substr($acct, -4) : $acct;

        $destinationSummary = $hasBank
            ? "{$profile->bank_ifsc} ({$masked})"
            : ($hasUpi ? "UPI: {$profile->upi_id}" : null);

        return response()->json([
            'wallet' => $wallet,
            'transactions' => $transactions,
            'payouts' => $payouts,
            'payout_config' => [
                'min_payout_amount' => (float) Setting::getValue('min_payout_amount', 10.00),
                'auto_payout_enabled' => (bool) Setting::getValue('auto_payout_enabled', false),
                'razorpayx_enabled' => $razorpay->hasRazorpayXConfigured(),
                'has_bank_or_upi' => $hasBank || $hasUpi,
                'destination_summary' => $destinationSummary,
            ],
        ]);
    }

    public function requestPayout(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:1'],
        ]);

        $payout = $this->payoutService->requestPayout($request->user(), (float) $validated['amount']);

        $message = $payout->payout_mode === 'razorpayx'
            ? ($payout->status === 'processed'
                ? 'Payout credited to your bank via RazorpayX.'
                : 'RazorpayX bank payout queued and processing.')
            : 'Payout requested. Admin will process it shortly.';

        return response()->json([
            'message' => $message,
            'payout' => $payout,
        ], 201);
    }
}
