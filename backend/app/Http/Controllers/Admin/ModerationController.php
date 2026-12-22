<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\OwnerVerification;
use App\Models\Product;
use App\Models\User;
use App\Services\OwnerOnboardingService;
use App\Services\ProductService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ModerationController extends Controller
{
    public function __construct(
        private readonly OwnerOnboardingService $onboardingService,
        private readonly ProductService $productService,
    ) {}

    public function owners(Request $request): View
    {
        $owners = User::whereHas('roles', fn ($q) => $q->where('name', UserRole::OWNER->value))
            ->with(['ownerProfile', 'ownerVerifications' => fn ($q) => $q->latest()])
            ->withCount('products')
            ->when($request->query('kyc_status'), fn ($q, $status) => $q->whereHas('ownerProfile', fn ($pq) => $pq->where('kyc_status', $status)))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('admin.owners', compact('owners'));
    }

    public function downloadVerificationDocument(OwnerVerification $verification, string $side): StreamedResponse
    {
        $path = $side === 'back' ? $verification->back_file_path : $verification->front_file_path;
        abort_unless($path && Storage::disk(config('filesystems.default', 'local'))->exists($path), 404);

        return Storage::disk(config('filesystems.default', 'local'))->response($path);
    }

    public function reviewVerification(Request $request, OwnerVerification $verification): RedirectResponse
    {
        $validated = $request->validate([
            'decision' => ['required', 'in:approve,reject'],
            'rejection_reason' => ['required_if:decision,reject', 'nullable', 'string', 'max:500'],
        ]);

        $this->onboardingService->reviewVerification(
            $verification,
            $request->user(),
            $validated['decision'] === 'approve',
            $validated['rejection_reason'] ?? null
        );

        return back()->with('success', 'Owner verification updated.');
    }

    public function suspendOwner(Request $request, User $user): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $this->onboardingService->suspendOwner($user, $request->user(), $validated['reason'] ?? null);

        return back()->with('success', 'Owner account suspended from listing products.');
    }

    public function products(Request $request): View
    {
        $products = Product::with(['owner', 'category', 'images'])
            ->when($request->query('status'), fn ($q, $status) => $q->where('status', $status))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('admin.products', compact('products'));
    }

    public function reviewProduct(Request $request, Product $product): RedirectResponse
    {
        $validated = $request->validate([
            'decision' => ['required', 'in:approve,reject'],
            'rejection_reason' => ['required_if:decision,reject', 'nullable', 'string', 'max:500'],
        ]);

        $this->productService->moderate(
            $product,
            $request->user(),
            $validated['decision'] === 'approve',
            $validated['rejection_reason'] ?? null
        );

        return back()->with('success', 'Product moderation status updated.');
    }
}
