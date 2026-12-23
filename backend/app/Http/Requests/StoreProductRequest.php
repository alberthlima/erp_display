<?php

namespace App\Http\Requests;

use App\Models\Category;
use App\Support\DynamicSchema;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('specs')) {
            $this->merge(['specs' => DynamicSchema::decode($this->input('specs'))]);
        }
    }

    public function rules(): array
    {
        $category = Category::find($this->input('category_id'));

        return array_merge([
            'brand_id' => ['required', 'exists:brands,id'],
            'category_id' => ['required', 'exists:categories,id'],
            'model_name' => ['required', 'string', 'max:150'],
            'slug' => ['sometimes', 'nullable', 'string', 'max:180', Rule::unique('products', 'slug')],
            'sku_base' => ['nullable', 'string', 'max:50'],
            'commercial_tier' => ['sometimes', 'string', 'max:50'],
            'form_factor' => ['nullable', 'string', 'max:50'],
            'cover_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'gallery' => ['nullable', 'array', 'max:4'],
            'gallery.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'commercial_description' => ['nullable', 'string'],
            'warranty_override_months' => ['nullable', 'integer', 'min:0', 'max:120'],
            'is_active' => ['sometimes', 'boolean'],
            'quick_create' => ['sometimes', 'boolean'],
        ], DynamicSchema::valueRules($category?->attributes_schema, 'specs', [], $this->boolean('quick_create')));
    }
}
