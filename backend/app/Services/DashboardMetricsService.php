<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProductStatus;
use App\Enums\UserRole;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\Category;
use App\Models\Commission;
use App\Models\OwnerPayout;
use App\Models\OwnerWallet;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Refund;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class DashboardMetricsService
{
    /**
     * @return array<string, int|float|string>
     */
    public function buyerMetrics(User $buyer): array
    {
        $base = Booking::where('buyer_id', $buyer->id);

        return [
            'total_bookings' => (clone $base)->count(),
            'upcoming_rentals' => (clone $base)->whereIn('status', [
                BookingStatus::PAYMENT_COMPLETED->value,
                BookingStatus::PENDING_OWNER_APPROVAL->value,
                BookingStatus::CONFIRMED->value,
                BookingStatus::READY_FOR_PICKUP->value,
            ])->count(),
            'active_rentals' => (clone $base)->whereIn('status', [
                BookingStatus::RENTED_OUT->value,
                BookingStatus::RETURN_PENDING->value,
                BookingStatus::OVERDUE->value,
            ])->count(),
            'completed_rentals' => (clone $base)->where('status', BookingStatus::COMPLETED->value)->count(),
            'cancelled_bookings' => (clone $base)->where('status', BookingStatus::CANCELLED->value)->count(),
            'pending_payments' => (clone $base)->where('status', BookingStatus::PENDING_PAYMENT->value)->count()
                + $buyer->buyerBookings()->whereHas('lateReturnCharges', fn ($q) => $q->whereIn('status', ['pending', 'invoiced']))->count(),
        ];
    }

    /**
     * @return array<string, int|float|string>
     */
    public function ownerMetrics(User $owner): array
    {
        $wallet = OwnerWallet::firstOrCreate(['owner_id' => $owner->id]);
        $bookings = Booking::where('owner_id', $owner->id);

        return [
            'total_products' => Product::where('owner_id', $owner->id)->count(),
            'active_products' => Product::where('owner_id', $owner->id)->where('status', ProductStatus::ACTIVE->value)->count(),
            'total_bookings' => (clone $bookings)->count(),
            'pending_requests' => (clone $bookings)->where('status', BookingStatus::PENDING_OWNER_APPROVAL->value)->count(),
            'active_rentals' => (clone $bookings)->whereIn('status', [
                BookingStatus::RENTED_OUT->value,
                BookingStatus::RETURN_PENDING->value,
                BookingStatus::OVERDUE->value,
            ])->count(),
            'completed_rentals' => (clone $bookings)->where('status', BookingStatus::COMPLETED->value)->count(),
            'total_earnings' => (float) $wallet->total_earned,
            'platform_commission' => (float) $wallet->total_commission_deducted,
            'pending_balance' => (float) $wallet->pending_balance,
            'available_balance' => (float) $wallet->available_balance,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function adminMetrics(): array
    {
        return [
            'total_users' => User::count(),
            'total_buyers' => User::whereHas('roles', fn ($q) => $q->where('name', UserRole::BUYER->value))->count(),
            'total_owners' => User::whereHas('roles', fn ($q) => $q->where('name', UserRole::OWNER->value))->count(),
            'total_products' => Product::count(),
            'active_products' => Product::where('status', ProductStatus::ACTIVE->value)->count(),
            'pending_approvals' => Product::where('status', ProductStatus::PENDING_APPROVAL->value)->count(),
            'total_bookings' => Booking::count(),
            'active_rentals' => Booking::whereIn('status', [
                BookingStatus::RENTED_OUT->value,
                BookingStatus::RETURN_PENDING->value,
                BookingStatus::OVERDUE->value,
            ])->count(),
            'completed_rentals' => Booking::where('status', BookingStatus::COMPLETED->value)->count(),
            'cancelled_bookings' => Booking::where('status', BookingStatus::CANCELLED->value)->count(),
            'total_revenue' => (float) Payment::where('status', PaymentStatus::CAPTURED->value)->sum('amount'),
            'platform_commission' => (float) Commission::whereIn('status', ['pending', 'earned'])->sum('commission_amount'),
            'owner_earnings' => (float) Commission::whereIn('status', ['pending', 'earned'])->sum('owner_net_amount'),
            'pending_payouts' => (float) OwnerPayout::whereIn('status', ['requested', 'approved', 'processing'])->sum('amount'),
            'total_refunds' => (float) Refund::where('status', 'processed')->sum('amount'),
            'monthly_series' => $this->monthlyBookingSeries(),
            'category_breakdown' => $this->categoryBreakdown(),
            'recent_activities' => ActivityLog::with('user:id,name')->latest('created_at')->limit(8)->get(),
        ];
    }

    /**
     * @return list<array{name: string, count: int}>
     */
    private function categoryBreakdown(): array
    {
        return Category::withCount('products')
            ->orderByDesc('products_count')
            ->limit(6)
            ->get()
            ->map(fn (Category $c) => [
                'name' => $c->name,
                'count' => (int) $c->products_count,
            ])
            ->all();
    }

    /**
     * @return list<array{label: string, bookings: int, volume: float}>
     */
    private function monthlyBookingSeries(): array
    {
        $rows = Booking::query()
            ->select(
                DB::raw("DATE_FORMAT(created_at, '%Y-%m') as ym"),
                DB::raw('COUNT(*) as total_bookings'),
                DB::raw('COALESCE(SUM(rental_amount), 0) as total_volume')
            )
            ->when(
                DB::getDriverName() === 'sqlite',
                fn ($q) => $q->select(
                    DB::raw("strftime('%Y-%m', created_at) as ym"),
                    DB::raw('COUNT(*) as total_bookings'),
                    DB::raw('COALESCE(SUM(rental_amount), 0) as total_volume')
                )
            )
            ->where('created_at', '>=', now()->subMonths(5)->startOfMonth())
            ->groupBy('ym')
            ->orderBy('ym')
            ->get();

        return $rows->map(fn ($r) => [
            'label' => (string) $r->ym,
            'bookings' => (int) $r->total_bookings,
            'volume' => (float) $r->total_volume,
        ])->all();
    }
}
