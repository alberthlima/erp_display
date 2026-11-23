<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'brand_id',
        'category_id',
        'model_name',
        'slug',
        'sku_base',
        'commercial_tier',
        'form_factor',
        'screen_size',
        'screen_resolution',
        'screen_type',
        'is_touch',
        'keyboard_type',
        'has_webcam',
        'connectivity_ports',
        'cover_image_path',
        'official_images',
        'commercial_description',
        'warranty_override_months',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_touch' => 'boolean',
            'has_webcam' => 'boolean',
            'official_images' => 'array',
            'warranty_override_months' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Marca del producto.
     */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    /**
     * Categoría / Tipo de producto.
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * Variantes de hardware y condición (CAT A, B, C, D).
     */
    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class);
    }

    /**
     * Scope para productos activos.
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Calcula la garantía (en meses) correspondiente a un grado (CAT A, B, C, D).
     * Si el modelo tiene override, lo utiliza; si no, toma la regla de su categoría.
     */
    public function calculateWarrantyForGrade(string $grade): int
    {
        if ($this->warranty_override_months !== null) {
            return $this->warranty_override_months;
        }

        $category = $this->category;
        if (! $category) {
            return 12;
        }

        return match (strtoupper($grade)) {
            'A' => $category->warranty_a_months,
            'B' => $category->warranty_b_months,
            'C' => $category->warranty_c_months,
            'D' => $category->warranty_d_months,
            default => 12,
        };
    }
}
