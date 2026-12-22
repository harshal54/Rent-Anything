<?php

namespace App\Http\Requests\Owner;

use Illuminate\Foundation\Http\FormRequest;

class StoreProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canListProducts() ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'min:3', 'max:200'],
            'category_id' => ['required', 'exists:categories,id'],
            'subcategory_id' => ['nullable', 'exists:subcategories,id'],
            'description' => ['required', 'string', 'min:10', 'max:5000'],
            'specifications' => ['nullable'],
            'price_per_day' => ['required', 'numeric', 'min:1', 'max:1000000'],
            'price_per_hour' => ['nullable', 'numeric', 'min:1', 'max:500000'],
            'security_deposit' => ['nullable', 'numeric', 'min:0', 'max:5000000'],
            'late_fee_per_day' => ['nullable', 'numeric', 'min:0', 'max:500000'],
            'quantity' => ['required', 'integer', 'min:1', 'max:1000'],
            'min_rental_hours' => ['nullable', 'integer', 'min:1', 'max:720'],
            'max_rental_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'location_address' => ['required', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:100'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'pickup_instructions' => ['nullable', 'string', 'max:2000'],
            'return_instructions' => ['nullable', 'string', 'max:2000'],
            'submit_for_approval' => ['nullable', 'boolean'],
            'images' => ['nullable', 'array', 'max:8'],
            'images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'availability' => ['nullable', 'array'],
        ];
    }
}
