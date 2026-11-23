<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCategoryRequest extends FormRequest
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
        $category = $this->route('category');

        return [
            'code' => ['sometimes', 'required', 'string', 'max:30', Rule::unique('categories', 'code')->ignore($category)],
            'name' => ['sometimes', 'required', 'string', 'max:100', Rule::unique('categories', 'name')->ignore($category)],
            'slug' => ['sometimes', 'nullable', 'string', 'max:120', Rule::unique('categories', 'slug')->ignore($category)],
            'description' => ['nullable', 'string'],
            'image' => ['sometimes', 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'warranty_a_months' => ['sometimes', 'required', 'integer', 'min:0', 'max:120'],
            'warranty_b_months' => ['sometimes', 'required', 'integer', 'min:0', 'max:120'],
            'warranty_c_months' => ['sometimes', 'required', 'integer', 'min:0', 'max:120'],
            'warranty_d_months' => ['sometimes', 'required', 'integer', 'min:0', 'max:120'],
            'requires_specs' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
