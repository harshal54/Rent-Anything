<?php

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;

class SettingSeeder extends Seeder
{
    public function run(): void
    {
        $defaults = [
            ['general', 'platform_name', 'RentAnything', 'string', true],
            ['general', 'contact_email', 'support@rentanything.local', 'string', true],
            ['general', 'contact_number', '+91 90000 00000', 'string', true],
            ['general', 'currency', 'INR', 'string', true],
            ['general', 'timezone', 'Asia/Kolkata', 'string', true],

            ['commission', 'default_commission_rate', '10.00', 'decimal', false],
            ['commission', 'late_fee_commission_rate', '10.00', 'decimal', false],
            ['commission', 'apply_commission_on_deposit', '0', 'bool', false],

            ['owner', 'owner_registration_fee', '999.00', 'decimal', true],
            ['owner', 'require_owner_verification', '1', 'bool', true],
            ['owner', 'require_product_approval', '1', 'bool', false],

            ['rental', 'default_min_rental_hours', '1', 'int', true],
            ['rental', 'default_max_rental_days', '30', 'int', true],
            ['rental', 'late_fee_calculation_mode', 'per_24_hours', 'string', true],
            ['rental', 'late_fee_grace_minutes', '60', 'int', true],
            ['rental', 'max_late_charge_multiplier', '3.00', 'decimal', false],
            ['rental', 'cancellation_free_window_hours', '24', 'int', true],

            ['payment', 'payment_mode', 'test', 'string', false],
            ['payment', 'razorpay_key_id', '', 'string', false],
            ['payment', 'razorpay_key_secret', '', 'secret', false],
            ['payment', 'razorpay_webhook_secret', '', 'secret', false],
            ['payment', 'razorpayx_account_number', '', 'string', false],
            ['payment', 'razorpayx_payout_mode', 'IMPS', 'string', false],
            ['payment', 'auto_payout_enabled', '0', 'bool', false],
            ['payment', 'min_payout_amount', '10.00', 'decimal', true],
        ];

        foreach ($defaults as [$group, $key, $value, $type, $isPublic]) {
            if (! Setting::where('key', $key)->exists()) {
                Setting::setValue($group, $key, $value, $type, $isPublic);
            }
        }
    }
}
