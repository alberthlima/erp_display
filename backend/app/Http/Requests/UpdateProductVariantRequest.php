<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProductVariantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $variant = $this->route('variant');

        return [
            'sku' => ['sometimes', 'nullable', 'string', 'max:100', Rule::unique('product_variants', 'sku')->ignore($variant)],
            'cpu' => ['nullable', 'string', 'max:100'],
            'ram_gb' => ['nullable', 'integer', 'min:0', 'max:512'],
            'storage_capacity' => ['nullable', 'string', 'max:50'],
            'storage_type' => ['nullable', 'string', 'max:50'],
            'gpu' => ['nullable', 'string', 'max:100'],
            'condition_grade' => ['sometimes', 'required', 'string', Rule::in(['A', 'B', 'C', 'D'])],
            'price' => ['sometimes', 'required', 'numeric', 'min:0'],
            'warranty_months' => ['sometimes', 'required', 'integer', 'min:0', 'max:120'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
