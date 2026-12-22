<?php

namespace App\Http\Requests\Owner;

use Illuminate\Foundation\Http\FormRequest;

class SubmitKycRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isOwner() ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'document_type' => ['required', 'in:aadhaar,pan,passport,driving_license,gst_certificate'],
            'document_number' => ['required', 'string', 'min:4', 'max:40'],
            'front_file' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
            'back_file' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ];
    }
}
