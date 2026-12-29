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

        if ($this->filled('battery_health') && is_numeric($this->input('battery_health'))) {
            $this->merge([
                'battery_health' => (int) round((float) $this->input('battery_health')),
            ]);
        }
    }

    public function rules(): array
    {
        $category = Product::with('category')->find($this->input('product_id'))?->category;

        return array_merge([
            'serial' => ['required', 'string', 'max:100'],
            'product_id' => ['required', 'exists:products,id'],
            'branch_id' => ['nullable', 'exists:branches,id'],
            'condition_grade' => ['required', 'string', Rule::in(['A', 'B', 'C+', 'C', 'D'])],
            'status' => [
                'required',
                'string',
                Rule::in([
                    'DISPONIBLE',
                    'DISPONIBLE_CON_DETALLE',
                    'EN_REPARACION',
                    'FALLA_SISTEMA',
                    'EN_ESPERA_REPUESTO',
                    'EN_TESTEO',
                    'PARA_REPUESTO',
                    'SIN_SOLUCION',
                ]),
            ],

            // Diagnóstico y batería
            'defects' => ['nullable', 'array'],
            'details' => ['nullable', 'string'],
            'battery_health' => ['nullable', 'integer', 'min:0', 'max:100'],
            'battery_cycles' => ['nullable', 'integer', 'min:0'],
            'testing_started_at' => ['nullable', 'date'],

            // Conciliación en mesa de testeo (modelo/serial distintos al manifiesto)
            'allow_model_change' => ['sometimes', 'boolean'],
            'replace_unit_id' => ['sometimes', 'nullable', 'integer', 'exists:inventory_units,id'],
        ], $this->variantRules($category));
    }
}
