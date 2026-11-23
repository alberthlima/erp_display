<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Category extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'code',
        'name',
        'slug',
        'description',
        'image_path',
        'warranty_a_months',
        'warranty_b_months',
        'warranty_c_months',
        'warranty_d_months',
        'requires_specs',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'warranty_a_months' => 'integer',
            'warranty_b_months' => 'integer',
            'warranty_c_months' => 'integer',
            'warranty_d_months' => 'integer',
            'requires_specs' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Scope para categorías activas.
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope para categorías que requieren variantes de hardware (CPU/RAM/Disco).
     */
    public function scopeWithSpecs(Builder $query): Builder
    {
        return $query->where('requires_specs', true);
    }
}
