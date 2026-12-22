<?php

namespace App\Services;

use App\Enums\ProductStatus;
use App\Models\ActivityLog;
use App\Models\Product;
use App\Models\ProductAvailability;
use App\Models\ProductBlockedDate;
use App\Models\ProductImage;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ProductService
{
    /**
     * @param  array<string, mixed>  $data
     * @param  list<UploadedFile>  $images
     */
    public function create(User $owner, array $data, array $images = []): Product
    {
        return DB::transaction(function () use ($owner, $data, $images): Product {
            $submitForReview = (bool) ($data['submit_for_approval'] ?? true);
            $requireApproval = (bool) Setting::getValue('require_product_approval', true);

            $status = ProductStatus::DRAFT;
            if ($submitForReview) {
                $status = $requireApproval ? ProductStatus::PENDING_APPROVAL : ProductStatus::ACTIVE;
            }

            $product = Product::create([
                'owner_id' => $owner->id,
                'category_id' => $data['category_id'],
                'subcategory_id' => $data['subcategory_id'] ?? null,
                'title' => $data['title'],
                'slug' => $this->uniqueSlug($data['title']),
                'description' => $data['description'],
                'specifications_json' => $this->parseSpecifications($data['specifications'] ?? null),
                'price_per_day' => $data['price_per_day'],
                'price_per_hour' => $data['price_per_hour'] ?? null,
                'security_deposit' => $data['security_deposit'] ?? 0,
                'late_fee_per_day' => $data['late_fee_per_day'] ?? 0,
                'quantity' => $data['quantity'],
                'min_rental_hours' => $data['min_rental_hours'] ?? 24,
                'max_rental_days' => $data['max_rental_days'] ?? 30,
                'location_address' => $data['location_address'],
                'city' => $data['city'],
                'state' => $data['state'] ?? null,
                'latitude' => $data['latitude'] ?? null,
                'longitude' => $data['longitude'] ?? null,
                'pickup_instructions' => $data['pickup_instructions'] ?? null,
                'return_instructions' => $data['return_instructions'] ?? null,
                'status' => $status,
            ]);

            $this->seedDefaultAvailability($product, $data['availability'] ?? null);
            $this->storeImages($product, $images);

            ActivityLog::create([
                'user_id' => $owner->id,
                'action' => 'owner.product_created',
                'subject_type' => Product::class,
                'subject_id' => $product->id,
                'created_at' => now(),
            ]);

            return $product->load(['images', 'category', 'subcategory', 'availabilities']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<UploadedFile>  $newImages
     */
    public function update(Product $product, array $data, array $newImages = []): Product
    {
        return DB::transaction(function () use ($product, $data, $newImages): Product {
            $requireApproval = (bool) Setting::getValue('require_product_approval', true);
            $nextStatus = $product->status;

            if (! empty($data['submit_for_approval'])) {
                $nextStatus = $requireApproval ? ProductStatus::PENDING_APPROVAL : ProductStatus::ACTIVE;
            } elseif (isset($data['toggle_active'])) {
                if ($product->status === ProductStatus::ACTIVE) {
                    $nextStatus = ProductStatus::INACTIVE;
                } elseif (in_array($product->status, [ProductStatus::INACTIVE, ProductStatus::APPROVED], true)) {
                    $nextStatus = ProductStatus::ACTIVE;
                }
            }

            $product->update([
                'category_id' => $data['category_id'] ?? $product->category_id,
                'subcategory_id' => $data['subcategory_id'] ?? $product->subcategory_id,
                'title' => $data['title'] ?? $product->title,
                'description' => $data['description'] ?? $product->description,
                'specifications_json' => array_key_exists('specifications', $data)
                    ? $this->parseSpecifications($data['specifications'])
                    : $product->specifications_json,
                'price_per_day' => $data['price_per_day'] ?? $product->price_per_day,
                'price_per_hour' => array_key_exists('price_per_hour', $data) ? $data['price_per_hour'] : $product->price_per_hour,
                'security_deposit' => $data['security_deposit'] ?? $product->security_deposit,
                'late_fee_per_day' => $data['late_fee_per_day'] ?? $product->late_fee_per_day,
                'quantity' => $data['quantity'] ?? $product->quantity,
                'min_rental_hours' => $data['min_rental_hours'] ?? $product->min_rental_hours,
                'max_rental_days' => $data['max_rental_days'] ?? $product->max_rental_days,
                'location_address' => $data['location_address'] ?? $product->location_address,
                'city' => $data['city'] ?? $product->city,
                'state' => $data['state'] ?? $product->state,
                'pickup_instructions' => $data['pickup_instructions'] ?? $product->pickup_instructions,
                'return_instructions' => $data['return_instructions'] ?? $product->return_instructions,
                'status' => $nextStatus,
            ]);

            if (! empty($data['availability']) && is_array($data['availability'])) {
                $this->seedDefaultAvailability($product, $data['availability']);
            }

            if (! empty($data['delete_image_ids']) && is_array($data['delete_image_ids'])) {
                $toDelete = $product->images()->whereIn('id', $data['delete_image_ids'])->get();
                foreach ($toDelete as $img) {
                    $this->deleteImage($img);
                }
            }

            if ($newImages !== []) {
                $this->storeImages($product, $newImages);
            }

            return $product->fresh(['images', 'category', 'subcategory', 'availabilities']);
        });
    }

    public function deleteImage(ProductImage $image): void
    {
        $disk = config('filesystems.public_disk', 'public');
        Storage::disk($disk)->delete($image->file_path);
        $wasPrimary = $image->is_primary;
        $productId = $image->product_id;
        $image->delete();

        if ($wasPrimary) {
            ProductImage::where('product_id', $productId)->orderBy('sort_order')->first()?->update(['is_primary' => true]);
        }
    }

    public function addBlockedDate(Product $product, string $startAt, string $endAt, int $quantity = 1, ?string $reason = null): ProductBlockedDate
    {
        return ProductBlockedDate::create([
            'product_id' => $product->id,
            'blocked_start_at' => $startAt,
            'blocked_end_at' => $endAt,
            'blocked_quantity' => min($quantity, $product->quantity),
            'reason' => $reason,
        ]);
    }

    public function moderate(Product $product, User $admin, bool $approve, ?string $reason = null): Product
    {
        $product->update([
            'status' => $approve ? ProductStatus::ACTIVE : ProductStatus::REJECTED,
            'rejection_reason' => $approve ? null : $reason,
        ]);

        ActivityLog::create([
            'user_id' => $admin->id,
            'action' => $approve ? 'admin.product_approved' : 'admin.product_rejected',
            'subject_type' => Product::class,
            'subject_id' => $product->id,
            'properties_json' => ['reason' => $reason],
            'created_at' => now(),
        ]);

        return $product->fresh();
    }

    /**
     * @param  list<UploadedFile>  $images
     */
    private function storeImages(Product $product, array $images): void
    {
        $disk = config('filesystems.public_disk', 'public');
        $hasPrimary = $product->images()->where('is_primary', true)->exists();
        $nextOrder = (int) $product->images()->max('sort_order');

        foreach ($images as $file) {
            $path = $file->store("products/{$product->id}", $disk);
            ProductImage::create([
                'product_id' => $product->id,
                'file_path' => $path,
                'is_primary' => ! $hasPrimary,
                'sort_order' => ++$nextOrder,
            ]);
            $hasPrimary = true;
        }
    }

    /**
     * @param  array<int, array<string, mixed>>|null  $schedule
     */
    private function seedDefaultAvailability(Product $product, ?array $schedule): void
    {
        for ($day = 0; $day <= 6; $day++) {
            $dayCfg = $schedule[$day] ?? [];
            ProductAvailability::updateOrCreate(
                ['product_id' => $product->id, 'day_of_week' => $day],
                [
                    'open_time' => $dayCfg['open_time'] ?? '09:00:00',
                    'close_time' => $dayCfg['close_time'] ?? '21:00:00',
                    'is_available' => isset($dayCfg['is_available']) ? (bool) $dayCfg['is_available'] : true,
                ]
            );
        }
    }

    /**
     * @return array<string, string>|null
     */
    private function parseSpecifications(mixed $raw): ?array
    {
        if (is_array($raw)) {
            $cleaned = [];
            foreach ($raw as $k => $v) {
                $key = trim((string) $k);
                $val = trim((string) $v);
                if ($key !== '' && $val !== '') {
                    $cleaned[$key] = $val;
                }
            }

            return $cleaned ?: null;
        }

        if (is_string($raw) && trim($raw) !== '') {
            $lines = preg_split('/\r\n|\r|\n/', $raw) ?: [];
            $parsed = [];
            foreach ($lines as $line) {
                if (str_contains($line, ':')) {
                    [$k, $v] = explode(':', $line, 2);
                    if (trim($k) !== '' && trim($v) !== '') {
                        $parsed[trim($k)] = trim($v);
                    }
                }
            }

            return $parsed ?: null;
        }

        return null;
    }

    private function uniqueSlug(string $title): string
    {
        $base = Str::slug($title) ?: 'product';
        $slug = $base;
        while (Product::withTrashed()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.strtolower(Str::random(5));
        }

        return $slug;
    }
}
