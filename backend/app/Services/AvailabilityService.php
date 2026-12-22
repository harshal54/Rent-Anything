<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Product;
use App\Models\ProductBlockedDate;
use Carbon\CarbonInterface;

class AvailabilityService
{
    /**
     * Calculate remaining available units of a product for a requested date/time window.
     */
    public function availableQuantity(Product $product, CarbonInterface $startAt, CarbonInterface $endAt): int
    {
        $bookedQty = (int) Booking::where('product_id', $product->id)
            ->whereIn('status', BookingStatus::inventoryLockingValues())
            ->where('start_at', '<', $endAt)
            ->where('end_at', '>', $startAt)
            ->sum('quantity');

        $blockedQty = (int) ProductBlockedDate::where('product_id', $product->id)
            ->where('blocked_start_at', '<', $endAt)
            ->where('blocked_end_at', '>', $startAt)
            ->sum('blocked_quantity');

        return max(0, $product->quantity - $bookedQty - $blockedQty);
    }

    /**
     * Return upcoming booked/blocked windows for displaying the product availability calendar.
     *
     * @return list<array{start_at: string, end_at: string, quantity: int, type: string}>
     */
    public function calendarWindows(Product $product, int $daysAhead = 60): array
    {
        $from = now()->startOfDay();
        $to = now()->addDays($daysAhead)->endOfDay();

        $bookings = Booking::where('product_id', $product->id)
            ->whereIn('status', BookingStatus::inventoryLockingValues())
            ->where('end_at', '>=', $from)
            ->where('start_at', '<=', $to)
            ->get(['start_at', 'end_at', 'quantity'])
            ->toBase()
            ->map(fn (Booking $b) => [
                'start_at' => $b->start_at->toIso8601String(),
                'end_at' => $b->end_at->toIso8601String(),
                'quantity' => (int) $b->quantity,
                'type' => 'booked',
            ]);

        $blocked = ProductBlockedDate::where('product_id', $product->id)
            ->where('blocked_end_at', '>=', $from)
            ->where('blocked_start_at', '<=', $to)
            ->get(['blocked_start_at', 'blocked_end_at', 'blocked_quantity'])
            ->toBase()
            ->map(fn (ProductBlockedDate $d) => [
                'start_at' => $d->blocked_start_at->toIso8601String(),
                'end_at' => $d->blocked_end_at->toIso8601String(),
                'quantity' => (int) $d->blocked_quantity,
                'type' => 'blocked',
            ]);

        return $bookings->merge($blocked)->values()->all();
    }
}
