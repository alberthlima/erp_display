<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreBranchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:20', Rule::unique('branches', 'code')],
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::in(['warehouse', 'store', 'workshop'])],
            'is_active' => ['sometimes', 'boolean'],
            'allows_sales' => ['sometimes', 'boolean'],
            'is_public' => ['sometimes', 'boolean'],
            'city' => ['required', 'string', 'max:100'],
            'country' => ['sometimes', 'string', 'max:100'],
            'zone' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'google_maps_url' => ['nullable', 'string', 'max:500'],
            'map_embed' => ['nullable', 'string'],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:255'],
            'facebook_url' => ['nullable', 'string', 'max:255'],
            'schedule_weekdays' => ['nullable', 'string', 'max:100'],
            'schedule_saturday' => ['nullable', 'string', 'max:100'],
            'schedule_sunday' => ['nullable', 'string', 'max:100'],
        ];
    }
}
