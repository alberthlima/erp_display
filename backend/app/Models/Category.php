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

    /**
     * Reglas de garantía y publicación por CAT (A, B, C, D).
     */
    public function gradeRules(): HasMany
    {
        return $this->hasMany(CategoryGradeRule::class)->orderBy('grade');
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
     * Crea/actualiza las reglas por CAT. Los CAT no enviados conservan su regla
     * (o toman el valor por defecto si aún no existe).
     *
     * @param  array<int, array{grade:string, name?:?string, warranty_months?:int, publish_web?:bool}>  $rules
     */
    public function syncGradeRules(array $rules = []): void
    {
        $byGrade = collect($rules)->keyBy(fn ($r) => strtoupper($r['grade']));

        foreach (CategoryGradeRule::GRADES as $grade) {
            $existing = $this->gradeRules()->where('grade', $grade)->first();
            $defaults = self::DEFAULT_GRADE_RULES[$grade];
            $input = $byGrade->get($grade);

            if (! $input && $existing) {
                continue;
            }

            $this->gradeRules()->updateOrCreate(['grade' => $grade], [
                'name' => $input['name'] ?? $existing?->name ?? $defaults['name'],
                'warranty_months' => $input['warranty_months'] ?? $existing?->warranty_months ?? $defaults['warranty_months'],
                'publish_web' => $input['publish_web'] ?? $existing?->publish_web ?? $defaults['publish_web'],
            ]);
        }

        $this->unsetRelation('gradeRules');
    }

    /**
     * Garantía en meses para un CAT en esta categoría.
     */
    public function warrantyForGrade(string $grade): int
    {
        $grade = strtoupper($grade);
        $rule = $this->gradeRules->firstWhere('grade', $grade);

        return $rule?->warranty_months
            ?? self::DEFAULT_GRADE_RULES[$grade]['warranty_months']
            ?? 12;
    }

    /**
     * ¿Este CAT se publica en Web / IA para esta categoría?
     */
    public function publishesGrade(string $grade): bool
    {
        $grade = strtoupper($grade);
        $rule = $this->gradeRules->firstWhere('grade', $grade);

        return $rule?->publish_web
            ?? self::DEFAULT_GRADE_RULES[$grade]['publish_web']
            ?? false;
    }
}
