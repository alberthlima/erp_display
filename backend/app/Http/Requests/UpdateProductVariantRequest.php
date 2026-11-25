<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\BuildsVariantRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProductVariantRequest extends FormRequest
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
        $variant = $this->route('variant');
        $category = $variant?->product()->with('category')->first()?->category;

        return array_merge([
            'sku' => ['sometimes', 'nullable', 'string', 'max:100', Rule::unique('product_variants', 'sku')->ignore($variant)],
            'is_active' => ['sometimes', 'boolean'],
        ], $this->variantRules($category, true), $this->pricesRules());
    }
}
