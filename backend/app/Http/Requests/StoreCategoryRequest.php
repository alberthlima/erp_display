<?php

namespace App\Http\Requests;

use App\Support\DynamicSchema;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        foreach (['attributes_schema', 'variant_schema'] as $key) {
            if ($this->has($key)) {
                $this->merge([$key => DynamicSchema::decode($this->input($key))]);
            }
        }
    }

    public function rules(): array
    {
        return array_merge([
            'code' => ['required', 'string', 'max:30', Rule::unique('categories', 'code')],
            'name' => ['required', 'string', 'max:100', Rule::unique('categories', 'name')],
            'slug' => ['sometimes', 'nullable', 'string', 'max:120', Rule::unique('categories', 'slug')],
            'description' => ['nullable', 'string'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'requires_specs' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ], DynamicSchema::definitionRules('attributes_schema'), DynamicSchema::definitionRules('variant_schema'));
    }
}
