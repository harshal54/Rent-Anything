<?php

namespace App\Http\Requests\Owner;

use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;

class UpdateProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        $product = $this->route('product');

        return $product instanceof Product && ($this->user()?->can('update', $product) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'required', 'string', 'min:3', 'max:200'],
            'category_id' => ['sometimes', 'required', 'exists:categories,id'],
            'subcategory_id' => ['nullable', 'exists:subcategories,id'],
            'description' => ['sometimes', 'required', 'string', 'min:10', 'max:5000'],
            'specifications' => ['nullable'],
            'price_per_day' => ['sometimes', 'required', 'numeric', 'min:1', 'max:1000000'],
            'price_per_hour' => ['nullable', 'numeric', 'min:1', 'max:500000'],
            'security_deposit' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:5000000'],
            'late_fee_per_day' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:500000'],
            'quantity' => ['sometimes', 'required', 'integer', 'min:1', 'max:1000'],
            'min_rental_hours' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:720'],
            'max_rental_days' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:365'],
            'location_address' => ['sometimes', 'required', 'string', 'max:255'],
            'city' => ['sometimes', 'required', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:100'],
            'pickup_instructions' => ['nullable', 'string', 'max:2000'],
            'return_instructions' => ['nullable', 'string', 'max:2000'],
            'submit_for_approval' => ['nullable', 'boolean'],
            'toggle_active' => ['nullable', 'boolean'],
            'delete_image_ids' => ['nullable', 'array'],
            'delete_image_ids.*' => ['integer'],
            'images' => ['nullable', 'array', 'max:8'],
            'images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'availability' => ['nullable', 'array'],
        ];
    }
}
