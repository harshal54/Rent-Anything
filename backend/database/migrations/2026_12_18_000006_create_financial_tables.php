<?php

use App\Enums\PaymentStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->string('payment_reference', 60)->unique();
            $table->foreignId('user_id')->constrained();
            $table->foreignId('booking_id')->nullable()->constrained()->nullOnDelete();
            $table->string('payment_type', 40);
            $table->string('razorpay_order_id', 100)->unique();
            $table->string('razorpay_payment_id', 100)->nullable()->index();
            $table->string('razorpay_signature')->nullable();
            $table->decimal('amount', 12, 2);
            $table->decimal('rental_component', 12, 2)->default(0);
            $table->decimal('deposit_component', 12, 2)->default(0);
            $table->string('currency', 10)->default('INR');
            $table->string('status', 30)->default(PaymentStatus::CREATED->value);
            $table->string('idempotency_key', 100)->unique();
            $table->json('gateway_payload_json')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();

            $table->index(['booking_id', 'payment_type', 'status']);
            $table->index(['user_id', 'status']);
        });

        Schema::table('late_return_charges', function (Blueprint $table) {
            $table->foreign('payment_id')->references('id')->on('payments')->nullOnDelete();
        });

        Schema::create('refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained();
            $table->foreignId('booking_id')->nullable()->constrained()->nullOnDelete();
            $table->string('razorpay_refund_id', 100)->nullable()->unique();
            $table->string('refund_type', 40); // booking_cancellation|deposit_release|partial_adjustment
            $table->decimal('amount', 12, 2);
            $table->text('reason')->nullable();
            $table->string('status', 30)->default('pending'); // pending|processed|failed
            $table->foreignId('processed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->index(['booking_id', 'status']);
        });

        Schema::create('commissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->string('source_type', 30)->default('rental'); // rental|late_fee
            $table->decimal('gross_amount', 12, 2);
            $table->decimal('commission_rate', 5, 2);
            $table->decimal('commission_amount', 12, 2);
            $table->decimal('owner_net_amount', 12, 2);
            $table->string('status', 30)->default('pending'); // pending|earned|reversed
            $table->timestamps();

            $table->index(['source_type', 'status']);
        });

        Schema::create('owner_wallets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->decimal('total_earned', 14, 2)->default(0);
            $table->decimal('total_commission_deducted', 14, 2)->default(0);
            $table->decimal('pending_balance', 14, 2)->default(0);
            $table->decimal('available_balance', 14, 2)->default(0);
            $table->decimal('withdrawn_balance', 14, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('owner_payouts', function (Blueprint $table) {
            $table->id();
            $table->string('payout_reference', 60)->unique();
            $table->foreignId('owner_id')->constrained('users');
            $table->foreignId('wallet_id')->constrained('owner_wallets');
            $table->decimal('amount', 12, 2);
            $table->json('bank_snapshot_json');
            $table->string('razorpay_payout_id', 100)->nullable()->index();
            $table->string('status', 30)->default('requested'); // requested|approved|processing|processed|rejected|failed
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->index(['owner_id', 'status']);
        });

        Schema::create('owner_wallet_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('wallet_id')->constrained('owner_wallets')->cascadeOnDelete();
            $table->foreignId('booking_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('payout_id')->nullable()->constrained('owner_payouts')->nullOnDelete();
            $table->string('type', 40); // credit_pending|release_available|debit_payout|reversal
            $table->decimal('amount', 12, 2);
            $table->decimal('balance_after', 14, 2);
            $table->string('description');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['wallet_id', 'created_at']);
        });

        Schema::create('security_deposits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('payment_id')->constrained();
            $table->decimal('held_amount', 12, 2);
            $table->decimal('deducted_amount', 12, 2)->default(0);
            $table->decimal('refunded_amount', 12, 2)->default(0);
            $table->string('status', 30)->default('held'); // held|partially_deducted|forfeited|refunded
            $table->timestamp('settled_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('security_deposits');
        Schema::dropIfExists('owner_wallet_transactions');
        Schema::dropIfExists('owner_payouts');
        Schema::dropIfExists('owner_wallets');
        Schema::dropIfExists('commissions');
        Schema::dropIfExists('refunds');
        Schema::table('late_return_charges', function (Blueprint $table) {
            $table->dropForeign(['payment_id']);
        });
        Schema::dropIfExists('payments');
    }
};
