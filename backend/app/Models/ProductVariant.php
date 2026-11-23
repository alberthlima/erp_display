<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProductVariant extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'product_id',
        'sku',
        'cpu',
        'ram_gb',
        'storage_capacity',
        'storage_type',
        'gpu',
        'condition_grade',
        'price',
        'warranty_months',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'ram_gb' => 'integer',
            'price' => 'float',
            'warranty_months' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Producto Master / Ficha técnica a la que pertenece esta variante.
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * Scope para variantes activas.
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope por grado cosmético (A, B, C, D).
     */
    public function scopeGrade(Builder $query, string $grade): Builder
    {
        return $query->where('condition_grade', strtoupper($grade));
    }
}
