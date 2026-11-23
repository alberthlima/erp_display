<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProcessTestingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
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
            // Hardware Specs (al vuelo)
            'cpu' => ['nullable', 'string', 'max:100'],
            'ram_gb' => ['nullable', 'integer', 'min:0', 'max:512'],
            'storage_capacity' => ['nullable', 'string', 'max:50'],
            'storage_type' => ['nullable', 'string', 'max:50'],
            'gpu' => ['nullable', 'string', 'max:100'],

            // Diagnóstico y Batería
            'defects' => ['nullable', 'array'],
            'details' => ['nullable', 'string'],
            'battery_health' => ['nullable', 'integer', 'min:0', 'max:100'],
            'battery_cycles' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
