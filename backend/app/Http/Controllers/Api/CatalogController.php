<?php

namespace App\Http\Controllers\Api;

use App\Enums\BookingStatus;
use App\Enums\ProductStatus;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Category;
use App\Models\Product;
use App\Services\AvailabilityService;
use App\Services\CatalogService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CatalogController extends Controller
{
    public function __construct(
        private readonly CatalogService $catalogService,
        private readonly AvailabilityService $availabilityService,
    ) {}

    public function categories(): JsonResponse
    {
        $categories = Category::where('is_active', true)
            ->with(['subcategories' => fn ($q) => $q->where('is_active', true)->orderBy('sort_order')])
            ->withCount(['products' => fn ($q) => $q->where('status', ProductStatus::ACTIVE->value)])
            ->orderBy('sort_order')
            ->get();

        return response()->json(['categories' => $categories]);
    }

    public function products(Request $request): JsonResponse
    {
        $products = $this->catalogService->searchProducts($request->all(), (int) $request->query('per_page', 15));

        return response()->json($products);
    }

    public function show(string $slug, Request $request): JsonResponse
    {
        $product = Product::where('slug', $slug)
            ->where('status', ProductStatus::ACTIVE->value)
            ->with([
                'category',
                'subcategory',
                'images',
                'owner:id,name,city',
                'owner.ownerProfile:id,user_id,business_name,city,kyc_status',
                'availabilities',
                'reviews' => fn ($q) => $q->where('is_visible', true)->with('buyer:id,name')->latest(),
            ])
            ->firstOrFail();

        $eligibleBooking = null;
        if ($authUser = auth('sanctum')->user()) {
            $eligibleBooking = Booking::where('product_id', $product->id)
                ->where('buyer_id', $authUser->id)
                ->where('status', BookingStatus::COMPLETED->value)
                ->with('review')
                ->latest('id')
                ->first();
        }

        return response()->json([
            'product' => $product,
            'calendar_windows' => $this->availabilityService->calendarWindows($product),
            'eligible_review_booking_id' => $eligibleBooking?->id,
            'my_review' => $eligibleBooking?->review,
        ]);
    }

    public function availability(Request $request, Product $product): JsonResponse
    {
        abort_unless($product->status === ProductStatus::ACTIVE, 404);

        $availableQty = $product->quantity;
        if ($request->filled(['start_at', 'end_at'])) {
            $start = Carbon::parse($request->string('start_at')->toString());
            $end = Carbon::parse($request->string('end_at')->toString());

            if ($end->lte($start)) {
                return response()->json(['message' => 'Return time must be after pickup time.'], 422);
            }

            $availableQty = $this->availabilityService->availableQuantity($product, $start, $end);
        }

        return response()->json([
            'product_id' => $product->id,
            'total_quantity' => $product->quantity,
            'available_quantity' => $availableQty,
            'calendar_windows' => $this->availabilityService->calendarWindows($product),
        ]);
    }
}
