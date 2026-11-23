<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $product = $this->route('product');

        return [
            'brand_id' => ['sometimes', 'required', 'exists:brands,id'],
            'category_id' => ['sometimes', 'required', 'exists:categories,id'],
            'model_name' => ['sometimes', 'required', 'string', 'max:150'],
            'slug' => ['sometimes', 'nullable', 'string', 'max:180', Rule::unique('products', 'slug')->ignore($product)],
            'sku_base' => ['nullable', 'string', 'max:50'],
            'commercial_tier' => ['sometimes', 'string', 'max:50'],
            'form_factor' => ['nullable', 'string', 'max:50'],
            'screen_size' => ['nullable', 'string', 'max:20'],
            'screen_resolution' => ['nullable', 'string', 'max:50'],
            'screen_type' => ['nullable', 'string', 'max:50'],
            'is_touch' => ['sometimes', 'boolean'],
            'keyboard_type' => ['nullable', 'string', 'max:50'],
            'has_webcam' => ['sometimes', 'boolean'],
            'connectivity_ports' => ['nullable', 'string', 'max:255'],
            'cover_image' => ['sometimes', 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'commercial_description' => ['nullable', 'string'],
            'warranty_override_months' => ['nullable', 'integer', 'min:0', 'max:120'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
