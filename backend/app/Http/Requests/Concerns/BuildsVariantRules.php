<?php

namespace App\Http\Requests\Concerns;

use App\Models\Category;
use App\Models\ProductVariant;
use App\Support\DynamicSchema;
use Illuminate\Validation\Rule;

trait BuildsVariantRules
{
    /**
     * Reglas de la variante técnica según la plantilla (variant_schema) de la categoría.
     */
    protected function variantRules(?Category $category, bool $partial = false): array
    {
        $base = [
            'cpu' => ['nullable', 'string', 'max:100'],
            'ram_gb' => ['nullable', 'integer', 'min:0', 'max:512'],
            'storage_capacity' => ['nullable', 'string', 'max:50'],
            'storage_type' => ['nullable', 'string', 'max:50'],
            'gpu' => ['nullable', 'string', 'max:100'],
        ];

        return array_merge(
            $base,
            DynamicSchema::valueRules($category?->variant_schema, 'variant_attrs', ProductVariant::COLUMN_KEYS, $partial)
        );
    }

    /**
     * Reglas del bloque opcional de precios por CAT al guardar una variante.
     */
    protected function pricesRules(): array
    {
        return [
            'prices' => ['sometimes', 'nullable', 'array'],
            'prices.*.grade' => ['required', Rule::in(['A', 'B', 'C', 'D']), 'distinct'],
            'prices.*.price' => ['required', 'numeric', 'min:0'],
        ];
    }

    protected function decodeJsonInputs(array $keys): void
    {
        foreach ($keys as $key) {
            if ($this->has($key)) {
                $this->merge([$key => DynamicSchema::decode($this->input($key))]);
            }
        }
    }
}
