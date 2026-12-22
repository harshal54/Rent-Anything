<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('owner_profiles', function (Blueprint $table): void {
            $table->string('razorpay_contact_id', 80)->nullable()->after('upi_id');
            $table->string('razorpay_fund_account_id', 80)->nullable()->after('razorpay_contact_id');
        });

        Schema::table('owner_payouts', function (Blueprint $table): void {
            $table->string('payout_mode', 20)->default('manual')->after('razorpay_payout_id');
            $table->text('failure_reason')->nullable()->after('rejection_reason');
            $table->json('gateway_response_json')->nullable()->after('failure_reason');
        });
    }

    public function down(): void
    {
        Schema::table('owner_payouts', function (Blueprint $table): void {
            $table->dropColumn(['payout_mode', 'failure_reason', 'gateway_response_json']);
        });

        Schema::table('owner_profiles', function (Blueprint $table): void {
            $table->dropColumn(['razorpay_contact_id', 'razorpay_fund_account_id']);
        });
    }
};
