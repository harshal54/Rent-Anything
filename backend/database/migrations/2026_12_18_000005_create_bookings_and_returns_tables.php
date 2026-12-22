<?php

use App\Enums\BookingStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->string('booking_reference', 40)->unique();
            $table->foreignId('product_id')->constrained();
            $table->foreignId('buyer_id')->constrained('users');
            $table->foreignId('owner_id')->constrained('users');
            $table->unsignedInteger('quantity')->default(1);
            $table->dateTime('start_at');
            $table->dateTime('end_at');
            $table->dateTime('actual_return_at')->nullable();
            $table->string('billing_unit', 10)->default('day'); // hour|day
            $table->unsignedInteger('billed_units');
            $table->decimal('unit_price_snapshot', 12, 2);
            $table->decimal('rental_amount', 12, 2);
            $table->decimal('security_deposit_amount', 12, 2)->default(0);
            $table->decimal('commission_rate_snapshot', 5, 2)->default(10.00);
            $table->decimal('commission_amount', 12, 2)->default(0);
            $table->decimal('owner_earning_amount', 12, 2)->default(0);
            $table->decimal('late_fee_rate_snapshot', 12, 2)->default(0);
            $table->decimal('late_fee_total', 12, 2)->default(0);
            $table->decimal('damage_charge_total', 12, 2)->default(0);
            $table->decimal('total_payable', 12, 2);
            $table->string('status', 40)->default(BookingStatus::PENDING_PAYMENT->value);
            $table->text('cancellation_reason')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['product_id', 'status', 'start_at', 'end_at'], 'bookings_availability_idx');
            $table->index(['buyer_id', 'status']);
            $table->index(['owner_id', 'status']);
            $table->index(['status', 'end_at']);
        });

        Schema::create('booking_status_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->string('from_status', 40)->nullable();
            $table->string('to_status', 40);
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('note')->nullable();
            $table->json('metadata_json')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['booking_id', 'created_at']);
        });

        Schema::create('rental_returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->unique()->constrained()->cascadeOnDelete();
            $table->timestamp('handover_confirmed_at')->nullable();
            $table->foreignId('handover_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('return_confirmed_at')->nullable();
            $table->foreignId('return_confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('condition_status', 30)->default('good'); // good|damaged|missing
            $table->text('damage_notes')->nullable();
            $table->json('damage_photos_json')->nullable();
            $table->decimal('additional_damage_charge', 12, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('late_return_charges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->dateTime('scheduled_return_at');
            $table->dateTime('calculated_at');
            $table->unsignedInteger('overdue_hours');
            $table->unsignedInteger('billable_late_days');
            $table->decimal('rate_per_day', 12, 2);
            $table->decimal('calculated_amount', 12, 2);
            $table->decimal('commission_rate', 5, 2)->default(0);
            $table->decimal('commission_amount', 12, 2)->default(0);
            $table->decimal('owner_amount', 12, 2)->default(0);
            $table->string('status', 30)->default('pending'); // pending|invoiced|paid|waived|disputed
            $table->unsignedBigInteger('payment_id')->nullable()->index();
            $table->timestamps();

            $table->index(['booking_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('late_return_charges');
        Schema::dropIfExists('rental_returns');
        Schema::dropIfExists('booking_status_histories');
        Schema::dropIfExists('bookings');
    }
};
