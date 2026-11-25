<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\BuildsVariantRules;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProductVariantRequest extends FormRequest
{
    use BuildsVariantRules;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->decodeJsonInputs(['variant_attrs', 'prices']);
    }

    public function rules(): array
    {
        $category = Product::with('category')->find($this->input('product_id'))?->category;

        return array_merge([
            'product_id' => ['required', 'exists:products,id'],
            'sku' => ['sometimes', 'nullable', 'string', 'max:100', Rule::unique('product_variants', 'sku')],
            'is_active' => ['sometimes', 'boolean'],
        ], $this->variantRules($category), $this->pricesRules());
    }
}
