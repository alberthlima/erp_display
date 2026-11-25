<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\BuildsVariantRules;
use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProcessTestingRequest extends FormRequest
{
    use BuildsVariantRules;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->decodeJsonInputs(['variant_attrs']);
    }

    public function rules(): array
    {
        $category = Product::with('category')->find($this->input('product_id'))?->category;

        return array_merge([
            'serial' => ['required', 'string', 'max:100'],
            'product_id' => ['required', 'exists:products,id'],
            'branch_id' => ['nullable', 'exists:branches,id'],
            'condition_grade' => ['required', 'string', Rule::in(['A', 'B', 'C', 'D'])],
            'status' => [
                'required',
                'string',
                Rule::in([
                    'DISPONIBLE',
                    'DISPONIBLE_CON_DETALLE',
                    'EN_ESPERA_REPUESTO',
                    'EN_TESTEO',
                    'PARA_REPUESTO',
                    'USADO_POR_GARANTIA',
                    'SIN_SOLUCION',
                    'EN_TRANSITO',
                    'VENDIDO',
                    'USO_INTERNO',
                ]),
            ],

            // Diagnóstico y batería
            'defects' => ['nullable', 'array'],
            'details' => ['nullable', 'string'],
            'battery_health' => ['nullable', 'integer', 'min:0', 'max:100'],
            'battery_cycles' => ['nullable', 'integer', 'min:0'],
        ], $this->variantRules($category));
    }
}
