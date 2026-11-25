<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class WarrantyRule extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'category_id',
        'product_id',
        'condition_grade',
        'min_price',
        'max_price',
        'hardware_months',
        'battery_months',
        'battery_override_only',
        'observations',
        'priority',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'min_price' => 'float',
            'max_price' => 'float',
            'hardware_months' => 'integer',
            'battery_months' => 'integer',
            'battery_override_only' => 'boolean',
            'priority' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
