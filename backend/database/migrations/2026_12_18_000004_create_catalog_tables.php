<?php

use App\Enums\ProductStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('slug', 120)->unique();
            $table->string('icon', 80)->nullable();
            $table->string('image_path')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['is_active', 'sort_order']);
        });

        Schema::create('subcategories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('slug', 120);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['category_id', 'slug']);
            $table->index(['category_id', 'is_active']);
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('category_id')->constrained();
            $table->foreignId('subcategory_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 200);
            $table->string('slug', 220)->unique();
            $table->text('description');
            $table->json('specifications_json')->nullable();
            $table->decimal('price_per_day', 12, 2);
            $table->decimal('price_per_hour', 12, 2)->nullable();
            $table->decimal('security_deposit', 12, 2)->default(0);
            $table->decimal('late_fee_per_day', 12, 2)->default(0);
            $table->unsignedInteger('quantity')->default(1);
            $table->unsignedInteger('min_rental_hours')->default(24);
            $table->unsignedInteger('max_rental_days')->default(30);
            $table->string('location_address');
            $table->string('city', 100);
            $table->string('state', 100)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->text('pickup_instructions')->nullable();
            $table->text('return_instructions')->nullable();
            $table->string('status', 30)->default(ProductStatus::DRAFT->value);
            $table->text('rejection_reason')->nullable();
            $table->decimal('avg_rating', 3, 2)->default(0);
            $table->unsignedInteger('total_reviews')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'category_id', 'city']);
            $table->index(['owner_id', 'status']);
            $table->index(['latitude', 'longitude']);
        });

        Schema::create('product_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('file_path');
            $table->boolean('is_primary')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['product_id', 'is_primary']);
        });

        Schema::create('product_availability', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('day_of_week'); // 0 (Sunday) - 6 (Saturday)
            $table->time('open_time')->default('09:00:00');
            $table->time('close_time')->default('21:00:00');
            $table->boolean('is_available')->default(true);
            $table->timestamps();

            $table->unique(['product_id', 'day_of_week']);
        });

        Schema::create('product_blocked_dates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->dateTime('blocked_start_at');
            $table->dateTime('blocked_end_at');
            $table->unsignedInteger('blocked_quantity')->default(1);
            $table->string('reason')->nullable();
            $table->timestamps();

            $table->index(['product_id', 'blocked_start_at', 'blocked_end_at'], 'pbd_product_range_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_blocked_dates');
        Schema::dropIfExists('product_availability');
        Schema::dropIfExists('product_images');
        Schema::dropIfExists('products');
        Schema::dropIfExists('subcategories');
        Schema::dropIfExists('categories');
    }
};
