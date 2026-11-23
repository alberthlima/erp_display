<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCategoryRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:30', Rule::unique('categories', 'code')],
            'name' => ['required', 'string', 'max:100', Rule::unique('categories', 'name')],
            'slug' => ['sometimes', 'nullable', 'string', 'max:120', Rule::unique('categories', 'slug')],
            'description' => ['nullable', 'string'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'warranty_a_months' => ['required', 'integer', 'min:0', 'max:120'],
            'warranty_b_months' => ['required', 'integer', 'min:0', 'max:120'],
            'warranty_c_months' => ['required', 'integer', 'min:0', 'max:120'],
            'warranty_d_months' => ['required', 'integer', 'min:0', 'max:120'],
            'requires_specs' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
