<?php

use App\Enums\KycStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('owner_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('business_name', 150)->nullable();
            $table->string('address_line')->nullable();
            $table->string('city', 100)->nullable();
            $table->string('state', 100)->nullable();
            $table->string('country', 100)->default('India');
            $table->string('postal_code', 20)->nullable();
            $table->string('bank_account_name', 150)->nullable();
            $table->text('bank_account_number_enc')->nullable();
            $table->string('bank_ifsc', 20)->nullable();
            $table->string('upi_id', 100)->nullable();
            $table->string('kyc_status', 30)->default(KycStatus::UNSUBMITTED->value);
            $table->boolean('onboarding_fee_paid')->default(false);
            $table->boolean('can_list_products')->default(false);
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->index(['kyc_status', 'can_list_products']);
        });

        Schema::create('buyer_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('default_address')->nullable();
            $table->string('city', 100)->nullable();
            $table->string('state', 100)->nullable();
            $table->string('country', 100)->default('India');
            $table->string('postal_code', 20)->nullable();
            $table->json('saved_addresses_json')->nullable();
            $table->timestamps();
        });

        Schema::create('owner_verifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('document_type', 50);
            $table->string('document_number_masked', 50)->nullable();
            $table->string('front_file_path');
            $table->string('back_file_path')->nullable();
            $table->string('status', 30)->default('pending');
            $table->text('rejection_reason')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status']);
        });

        Schema::create('owner_onboarding_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('razorpay_order_id', 100)->unique();
            $table->string('razorpay_payment_id', 100)->nullable()->index();
            $table->string('razorpay_signature')->nullable();
            $table->decimal('amount', 12, 2);
            $table->string('currency', 10)->default('INR');
            $table->string('status', 30)->default('created');
            $table->string('failure_reason')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->string('idempotency_key', 100)->unique();
            $table->timestamps();

            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('owner_onboarding_payments');
        Schema::dropIfExists('owner_verifications');
        Schema::dropIfExists('buyer_profiles');
        Schema::dropIfExists('owner_profiles');
    }
};
