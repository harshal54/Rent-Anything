<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\ProductStatus;
use App\Models\Product;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class CatalogService
{
    /**
     * Query active approved products with full multi-filter, availability, and sorting support.
     *
     * @param  array<string, mixed>  $filters
     */
    public function searchProducts(array $filters, int $perPage = 12): LengthAwarePaginator
    {
        $query = Product::query()
            ->where('status', ProductStatus::ACTIVE->value)
            ->with(['category', 'subcategory', 'images', 'owner.ownerProfile']);

        if (! empty($filters['q'])) {
            $term = trim((string) $filters['q']);
            $query->where(function ($q) use ($term): void {
                $q->where('title', 'like', "%{$term}%")
                    ->orWhere('description', 'like', "%{$term}%")
                    ->orWhere('city', 'like', "%{$term}%");
            });
        }

        if (! empty($filters['category'])) {
            $categorySlug = (string) $filters['category'];
            $query->whereHas('category', fn ($q) => $q->where('slug', $categorySlug));
        }

        if (! empty($filters['subcategory'])) {
            $subSlug = (string) $filters['subcategory'];
            $query->whereHas('subcategory', fn ($q) => $q->where('slug', $subSlug));
        }

        if (! empty($filters['city'])) {
            $city = trim((string) $filters['city']);
            $query->where('city', 'like', "%{$city}%");
        }

        if (isset($filters['min_price']) && $filters['min_price'] !== '' && $filters['min_price'] !== null) {
            $query->where('price_per_day', '>=', (float) $filters['min_price']);
        }

        if (isset($filters['max_price']) && $filters['max_price'] !== '' && $filters['max_price'] !== null) {
            $query->where('price_per_day', '<=', (float) $filters['max_price']);
        }

        if (($filters['rental_type'] ?? null) === 'hourly') {
            $query->whereNotNull('price_per_hour');
        } elseif (($filters['rental_type'] ?? null) === 'daily') {
            $query->where('price_per_day', '>', 0);
        }

        if (! empty($filters['start_at']) && ! empty($filters['end_at'])) {
            $startAt = Carbon::parse((string) $filters['start_at']);
            $endAt = Carbon::parse((string) $filters['end_at']);
            $reqQty = max(1, (int) ($filters['quantity'] ?? 1));

            if ($endAt->greaterThan($startAt)) {
                $locking = implode("','", BookingStatus::inventoryLockingValues());
                $query->whereRaw(
                    "(products.quantity - COALESCE((SELECT SUM(b.quantity) FROM bookings b WHERE b.product_id = products.id AND b.deleted_at IS NULL AND b.status IN ('{$locking}') AND b.start_at < ? AND b.end_at > ?), 0) - COALESCE((SELECT SUM(d.blocked_quantity) FROM product_blocked_dates d WHERE d.product_id = products.id AND d.blocked_start_at < ? AND d.blocked_end_at > ?), 0)) >= ?",
                    [$endAt->toDateTimeString(), $startAt->toDateTimeString(), $endAt->toDateTimeString(), $startAt->toDateTimeString(), $reqQty]
                );
            }
        }

        if (! empty($filters['lat']) && ! empty($filters['lng']) && DB::getDriverName() === 'mysql') {
            $lat = (float) $filters['lat'];
            $lng = (float) $filters['lng'];
            $radius = (float) ($filters['radius_km'] ?? 50);

            $query->selectRaw(
                'products.*, (6371 * acos(cos(radians(?)) * cos(radians(latitude)) * cos(radians(longitude) - radians(?)) + sin(radians(?)) * sin(radians(latitude)))) AS distance_km',
                [$lat, $lng, $lat]
            )->whereNotNull('latitude')
                ->whereNotNull('longitude')
                ->having('distance_km', '<=', $radius);
        }

        match ($filters['sort'] ?? 'newest') {
            'price_asc' => $query->orderBy('price_per_day'),
            'price_desc' => $query->orderByDesc('price_per_day'),
            'rating_desc' => $query->orderByDesc('avg_rating')->orderByDesc('total_reviews'),
            'nearest' => (! empty($filters['lat']) && DB::getDriverName() === 'mysql') ? $query->orderBy('distance_km') : $query->latest(),
            default => $query->latest(),
        };

        return $query->paginate($perPage)->withQueryString();
    }
}
