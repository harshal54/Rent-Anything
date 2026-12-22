<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Setting;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;

class PricingService
{
    /**
     * Validate rental window and compute full backend-authoritative price breakdown.
     *
     * @return array<string, int|float|string>
     */
    public function calculate(Product $product, CarbonInterface $startAt, CarbonInterface $endAt, int $quantity = 1): array
    {
        if ($quantity < 1 || $quantity > $product->quantity) {
            throw ValidationException::withMessages([
                'quantity' => ["Requested quantity must be between 1 and {$product->quantity}."],
            ]);
        }

        if ($endAt->lessThanOrEqualTo($startAt)) {
            throw ValidationException::withMessages([
                'end_at' => ['Return date and time must be after pickup date and time.'],
            ]);
        }

        $totalMinutes = (int) $startAt->diffInMinutes($endAt);
        $totalHours = $totalMinutes / 60;

        if ($totalHours < $product->min_rental_hours) {
            throw ValidationException::withMessages([
                'end_at' => ["Minimum rental duration for this product is {$product->min_rental_hours} hour(s)."],
            ]);
        }

        $maxHours = $product->max_rental_days * 24;
        if ($totalHours > $maxHours) {
            throw ValidationException::withMessages([
                'end_at' => ["Maximum rental duration for this product is {$product->max_rental_days} day(s)."],
            ]);
        }

        if ($product->price_per_hour !== null && $totalHours < 24) {
            $billingUnit = 'hour';
            $billedUnits = max(1, (int) ceil($totalMinutes / 60));
            $unitPrice = (float) $product->price_per_hour;
        } else {
            $billingUnit = 'day';
            $billedUnits = max(1, (int) ceil($totalHours / 24));
            $unitPrice = (float) $product->price_per_day;
        }

        $rentalAmount = round($unitPrice * $billedUnits * $quantity, 2);
        $securityDeposit = round((float) $product->security_deposit * $quantity, 2);
        $commissionRate = (float) Setting::getValue('default_commission_rate', 10.00);
        $commissionAmount = round($rentalAmount * ($commissionRate / 100), 2);
        $ownerEarning = round($rentalAmount - $commissionAmount, 2);
        $totalPayable = round($rentalAmount + $securityDeposit, 2);

        return [
            'quantity' => $quantity,
            'billing_unit' => $billingUnit,
            'billed_units' => $billedUnits,
            'unit_price_snapshot' => $unitPrice,
            'rental_amount' => $rentalAmount,
            'security_deposit_amount' => $securityDeposit,
            'commission_rate_snapshot' => $commissionRate,
            'commission_amount' => $commissionAmount,
            'owner_earning_amount' => $ownerEarning,
            'late_fee_rate_snapshot' => (float) $product->late_fee_per_day,
            'total_payable' => $totalPayable,
        ];
    }
}
