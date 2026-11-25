<?php

namespace App\Http\Requests;

use App\Support\DynamicSchema;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        foreach (['attributes_schema', 'variant_schema', 'grade_rules'] as $key) {
            if ($this->has($key)) {
                $this->merge([$key => DynamicSchema::decode($this->input($key))]);
            }
        }
    }

    public function rules(): array
    {
        $category = $this->route('category');

        return array_merge([
            'code' => ['sometimes', 'required', 'string', 'max:30', Rule::unique('categories', 'code')->ignore($category)],
            'name' => ['sometimes', 'required', 'string', 'max:100', Rule::unique('categories', 'name')->ignore($category)],
            'slug' => ['sometimes', 'nullable', 'string', 'max:120', Rule::unique('categories', 'slug')->ignore($category)],
            'description' => ['nullable', 'string'],
            'image' => ['sometimes', 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'requires_specs' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],

            'grade_rules' => ['sometimes', 'nullable', 'array', 'max:4'],
            'grade_rules.*.grade' => ['required', Rule::in(['A', 'B', 'C', 'D']), 'distinct'],
            'grade_rules.*.name' => ['sometimes', 'nullable', 'string', 'max:60'],
            'grade_rules.*.warranty_months' => ['required', 'integer', 'min:0', 'max:120'],
            'grade_rules.*.publish_web' => ['sometimes', 'boolean'],
        ], DynamicSchema::definitionRules('attributes_schema'), DynamicSchema::definitionRules('variant_schema'));
    }
}
