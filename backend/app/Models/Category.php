<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Category extends Model
{
    use HasFactory, SoftDeletes;

    /**
     * Reglas por defecto de CAT cuando la categoría no define las suyas.
     */
    public const DEFAULT_GRADE_RULES = [
        'A' => ['name' => 'CAT A', 'warranty_months' => 24, 'publish_web' => true],
        'B' => ['name' => 'CAT B', 'warranty_months' => 12, 'publish_web' => true],
        'C' => ['name' => 'CAT C', 'warranty_months' => 6, 'publish_web' => false],
        'D' => ['name' => 'CAT D', 'warranty_months' => 3, 'publish_web' => false],
    ];

    protected $fillable = [
        'code',
        'name',
        'slug',
        'description',
        'image_path',
        'attributes_schema',
        'variant_schema',
        'requires_specs',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'attributes_schema' => 'array',
            'variant_schema' => 'array',
            'requires_specs' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeWithSpecs(Builder $query): Builder
    {
        return $query->where('requires_specs', true);
    }

    /**
     * Garantía en meses por defecto para un CAT en esta categoría.
     */
    public function warrantyForGrade(string $grade): int
    {
        $grade = strtoupper($grade);

        return self::DEFAULT_GRADE_RULES[$grade]['warranty_months'] ?? 12;
    }

    /**
     * ¿Este CAT se publica en Web / IA para esta categoría?
     */
    public function publishesGrade(string $grade): bool
    {
        $grade = strtoupper($grade);

        return self::DEFAULT_GRADE_RULES[$grade]['publish_web'] ?? false;
    }
}
