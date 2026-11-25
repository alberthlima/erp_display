<?php

namespace App\Support;

use Closure;
use Illuminate\Validation\Rule;

/**
 * Plantillas dinámicas por categoría (attributes_schema y variant_schema).
 *
 * Formato de cada campo:
 *   { key, label, type, required?, options?, unit?, group?, filterable?, min?, max? }
 * Tipos: text, number, integer, boolean, select, combobox, multiselect.
 */
class DynamicSchema
{
    public const TYPES = ['text', 'number', 'integer', 'boolean', 'select', 'combobox', 'multiselect'];

    /**
     * Decodifica valores JSON enviados como string (multipart/form-data).
     */
    public static function decode(mixed $value): mixed
    {
        if (is_string($value)) {
            $decoded = json_decode($value, true);

            return json_last_error() === JSON_ERROR_NONE ? $decoded : $value;
        }

        return $value;
    }

    /**
     * Reglas para validar la DEFINICIÓN de una plantilla (al crear/editar categorías).
     */
    public static function definitionRules(string $attr): array
    {
        return [
            $attr => ['sometimes', 'nullable', 'array'],
            "$attr.*.key" => ['required', 'string', 'max:50', 'regex:/^[a-z][a-z0-9_]*$/', 'distinct'],
            "$attr.*.label" => ['required', 'string', 'max:100'],
            "$attr.*.type" => ['required', Rule::in(self::TYPES)],
            "$attr.*.required" => ['sometimes', 'boolean'],
            "$attr.*.options" => ['nullable', 'array', "required_if:$attr.*.type,select,multiselect"],
            "$attr.*.options.*" => ['string', 'max:100'],
            "$attr.*.unit" => ['sometimes', 'nullable', 'string', 'max:20'],
            "$attr.*.group" => ['sometimes', 'nullable', 'string', 'max:60'],
            "$attr.*.filterable" => ['sometimes', 'boolean'],
            "$attr.*.placeholder" => ['sometimes', 'nullable', 'string', 'max:150'],
            "$attr.*.default" => ['sometimes', 'nullable'],
            "$attr.*.min" => ['sometimes', 'nullable', 'numeric'],
            "$attr.*.max" => ['sometimes', 'nullable', 'numeric'],
        ];
    }

    /**
     * Reglas para validar VALORES contra una plantilla.
     *
     * @param  array|null  $schema  Lista de campos de la plantilla.
     * @param  string  $prefix  Contenedor de los valores (specs / variant_attrs).
     * @param  array  $columnKeys  Claves que viven como columnas (nivel raíz) en vez de dentro del JSON.
     * @param  bool  $partial  true en updates: los requeridos solo se exigen si vienen en el request.
     */
    public static function valueRules(?array $schema, string $prefix, array $columnKeys = [], bool $partial = false): array
    {
        $fields = array_values(array_filter($schema ?? [], fn ($f) => is_array($f) && isset($f['key'])));

        $rules = [
            $prefix => ['sometimes', 'nullable', 'array', self::unknownKeysRule(
                array_values(array_diff(array_column($fields, 'key'), $columnKeys))
            )],
        ];

        foreach ($fields as $field) {
            $key = $field['key'];
            $path = in_array($key, $columnKeys, true) ? $key : "$prefix.$key";
            $required = (bool) ($field['required'] ?? false);
            $options = array_map('strval', $field['options'] ?? []);
            $type = $field['type'] ?? 'text';

            $presence = $required
                ? array_filter([$partial ? 'sometimes' : null, 'required'])
                : ['nullable'];

            $rules[$path] = array_merge($presence, match ($type) {
                'number' => array_filter([
                    'numeric',
                    isset($field['min']) ? 'min:'.$field['min'] : null,
                    isset($field['max']) ? 'max:'.$field['max'] : null,
                ]),
                'integer' => array_filter([
                    'integer',
                    isset($field['min']) ? 'min:'.$field['min'] : null,
                    isset($field['max']) ? 'max:'.$field['max'] : null,
                ]),
                'boolean' => ['boolean'],
                'select' => $options ? [Rule::in($options)] : ['string', 'max:255'],
                'multiselect' => ['array'],
                default => ['string', 'max:255'], // text, combobox
            });

            if ($type === 'multiselect' && $options) {
                $rules["$path.*"] = [Rule::in($options)];
            }
        }

        return $rules;
    }

    /**
     * Rechaza claves que la plantilla no define (evita basura en el JSON).
     */
    private static function unknownKeysRule(array $allowed): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($allowed) {
            if (! is_array($value)) {
                return;
            }

            $unknown = array_diff(array_keys($value), $allowed);

            if ($unknown) {
                $fail('Campos no definidos en la plantilla de la categoría: '.implode(', ', $unknown).'.');
            }
        };
    }
}
