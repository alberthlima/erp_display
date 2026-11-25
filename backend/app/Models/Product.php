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
        'specs',
        'cover_image_path',
        'official_images',
        'commercial_description',
        'warranty_override_months',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'specs' => 'array',
            'official_images' => 'array',
            'warranty_override_months' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class);
    }

    public function units(): HasMany
    {
        return $this->hasMany(InventoryUnit::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Garantía (meses de hardware) calculada mediante el WarrantyCalculatorService.
     */
    public function calculateWarrantyForGrade(string $grade, ?float $price = null): int
    {
        if ($this->warranty_override_months !== null) {
            return $this->warranty_override_months;
        }

        $calculator = app(\App\Services\WarrantyCalculatorService::class);
        $res = $calculator->calculate($this->category_id, $grade, $price, $this->id);

        return $res['hardware_months'];
    }
}
