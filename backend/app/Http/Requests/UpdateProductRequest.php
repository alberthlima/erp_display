<?php

namespace App\Http\Requests;

use App\Models\Category;
use App\Support\DynamicSchema;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProductRequest extends FormRequest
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
        $product = $this->route('product');
        $category = $this->filled('category_id')
            ? Category::find($this->input('category_id'))
            : $product?->category;

        return array_merge([
            'brand_id' => ['sometimes', 'required', 'exists:brands,id'],
            'category_id' => ['sometimes', 'required', 'exists:categories,id'],
            'model_name' => ['sometimes', 'required', 'string', 'max:150'],
            'slug' => ['sometimes', 'nullable', 'string', 'max:180', Rule::unique('products', 'slug')->ignore($product)],
            'sku_base' => ['nullable', 'string', 'max:50'],
            'commercial_tier' => ['sometimes', 'string', 'max:50'],
            'form_factor' => ['nullable', 'string', 'max:50'],
            'cover_image' => ['sometimes', 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'remove_cover' => ['sometimes', 'boolean'],
            'gallery' => ['sometimes', 'nullable', 'array', 'max:4'],
            'gallery.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'delete_gallery_urls' => ['sometimes', 'nullable', 'array'],
            'delete_gallery_urls.*' => ['string'],
            'commercial_description' => ['nullable', 'string'],
            'warranty_override_months' => ['nullable', 'integer', 'min:0', 'max:120'],
            'is_active' => ['sometimes', 'boolean'],
        ], DynamicSchema::valueRules($category?->attributes_schema, 'specs', [], true));
    }
}
