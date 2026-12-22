<?php

namespace App\Http\Controllers\Api;

use App\Enums\BookingStatus;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Product;
use App\Models\Review;
use App\Services\AvailabilityService;
use App\Services\BookingService;
use App\Services\PricingService;
use Carbon\Carbon;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BookingController extends Controller
{
    use AuthorizesRequests;

    public function __construct(
        private readonly BookingService $bookingService,
        private readonly PricingService $pricingService,
        private readonly AvailabilityService $availabilityService,
    ) {}

    public function quote(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'product_id' => ['required', 'exists:products,id'],
            'start_at' => ['required', 'date'],
            'end_at' => ['required', 'date'],
            'quantity' => ['nullable', 'integer', 'min:1'],
        ]);

        $product = Product::findOrFail($validated['product_id']);
        $startAt = Carbon::parse($validated['start_at']);
        $endAt = Carbon::parse($validated['end_at']);
        $quantity = (int) ($validated['quantity'] ?? 1);

        $availableQty = $this->availabilityService->availableQuantity($product, $startAt, $endAt);
        $breakdown = $this->pricingService->calculate($product, $startAt, $endAt, $quantity);

        return response()->json([
            'available_quantity' => $availableQty,
            'is_available' => $availableQty >= $quantity,
            'breakdown' => $breakdown,
        ]);
    }

    public function buyerIndex(Request $request): JsonResponse
    {
        $bookings = Booking::where('buyer_id', $request->user()->id)
            ->with(['product.images', 'owner:id,name', 'review'])
            ->latest()
            ->paginate(15);

        return response()->json($bookings);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'product_id' => ['required', 'exists:products,id'],
            'start_at' => ['required', 'date'],
            'end_at' => ['required', 'date', 'after:start_at'],
            'quantity' => ['required', 'integer', 'min:1'],
        ]);

        $product = Product::findOrFail($validated['product_id']);
        $booking = $this->bookingService->createBooking(
            $request->user(),
            $product,
            Carbon::parse($validated['start_at']),
            Carbon::parse($validated['end_at']),
            (int) $validated['quantity']
        );

        return response()->json(['message' => 'Booking created.', 'booking' => $booking], 201);
    }

    public function show(Booking $booking): JsonResponse
    {
        $this->authorize('view', $booking);

        return response()->json([
            'booking' => $booking->load(['product.images', 'buyer:id,name,email,mobile', 'owner:id,name,email,mobile', 'statusHistories', 'payments', 'lateReturnCharges', 'rentalReturn', 'review']),
        ]);
    }

    public function cancel(Request $request, Booking $booking): JsonResponse
    {
        $this->authorize('cancel', $booking);
        $validated = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:500']]);
        $updated = $this->bookingService->cancel($booking, $request->user(), $validated['reason']);

        return response()->json(['message' => 'Booking cancelled.', 'booking' => $updated]);
    }

    public function extend(Request $request, Booking $booking): JsonResponse
    {
        $this->authorize('extend', $booking);
        $validated = $request->validate(['end_at' => ['required', 'date']]);
        $updated = $this->bookingService->extend($booking, $request->user(), Carbon::parse($validated['end_at']));

        return response()->json(['message' => 'Booking extended.', 'booking' => $updated]);
    }

    public function dispute(Request $request, Booking $booking): JsonResponse
    {
        $this->authorize('dispute', $booking);
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:150'],
            'description' => ['required', 'string', 'min:10', 'max:2000'],
        ]);
        $dispute = $this->bookingService->raiseDispute($booking, $request->user(), $validated['reason'], $validated['description']);

        return response()->json(['message' => 'Dispute raised.', 'dispute' => $dispute], 201);
    }

    public function review(Request $request, Booking $booking): JsonResponse
    {
        $this->authorize('view', $booking);

        if ((int) $booking->buyer_id !== (int) $request->user()->id) {
            return response()->json(['message' => 'Only the booking buyer can submit a review.'], 403);
        }

        if ($booking->status !== BookingStatus::COMPLETED) {
            return response()->json(['message' => 'You can review a rental only after completion.'], 422);
        }

        $validated = $request->validate([
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'comment' => ['nullable', 'string', 'max:1000'],
        ]);

        $review = Review::updateOrCreate(
            ['booking_id' => $booking->id],
            [
                'product_id' => $booking->product_id,
                'buyer_id' => $request->user()->id,
                'rating' => $validated['rating'],
                'comment' => $validated['comment'] ?? null,
                'is_visible' => true,
            ]
        );

        $product = $booking->product;
        $stats = Review::where('product_id', $product->id)->where('is_visible', true);
        $product->update([
            'total_reviews' => (int) $stats->count(),
            'avg_rating' => round((float) $stats->avg('rating'), 2),
        ]);

        return response()->json([
            'message' => 'Review submitted.',
            'review' => $review,
        ], 201);
    }

    public function ownerIndex(Request $request): JsonResponse
    {
        $bookings = Booking::where('owner_id', $request->user()->id)
            ->with(['product.images', 'buyer:id,name,mobile'])
            ->latest()
            ->paginate(15);

        return response()->json($bookings);
    }

    public function accept(Request $request, Booking $booking): JsonResponse
    {
        $this->authorize('manageAsOwner', $booking);

        return response()->json(['booking' => $this->bookingService->acceptByOwner($booking, $request->user())]);
    }

    public function reject(Request $request, Booking $booking): JsonResponse
    {
        $this->authorize('manageAsOwner', $booking);
        $validated = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:500']]);

        return response()->json(['booking' => $this->bookingService->rejectByOwner($booking, $request->user(), $validated['reason'])]);
    }

    public function ready(Request $request, Booking $booking): JsonResponse
    {
        $this->authorize('manageAsOwner', $booking);

        return response()->json(['booking' => $this->bookingService->markReadyForPickup($booking, $request->user())]);
    }

    public function handover(Request $request, Booking $booking): JsonResponse
    {
        $this->authorize('manageAsOwner', $booking);

        return response()->json(['booking' => $this->bookingService->confirmHandover($booking, $request->user())]);
    }

    public function confirmReturn(Request $request, Booking $booking): JsonResponse
    {
        $this->authorize('manageAsOwner', $booking);
        $validated = $request->validate([
            'condition_status' => ['required', 'in:good,damaged,missing'],
            'damage_notes' => ['nullable', 'string', 'max:1000'],
            'additional_damage_charge' => ['nullable', 'numeric', 'min:0'],
        ]);

        $updated = $this->bookingService->confirmReturn(
            $booking,
            $request->user(),
            $validated['condition_status'],
            $validated['damage_notes'] ?? null,
            (float) ($validated['additional_damage_charge'] ?? 0)
        );

        return response()->json(['booking' => $updated]);
    }
}
