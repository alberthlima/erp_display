<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class ProductVariant extends Model
{
    use HasFactory, SoftDeletes;

    /**
     * Ejes de variación que viven como columnas reales.
     */
    public const COLUMN_KEYS = ['cpu', 'ram_gb', 'storage_capacity', 'storage_type', 'gpu'];

    protected $fillable = [
        'product_id',
        'sku',
        'cpu',
        'ram_gb',
        'storage_capacity',
        'storage_type',
        'gpu',
        'variant_attrs',
        'signature',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'ram_gb' => 'integer',
            'variant_attrs' => 'array',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (ProductVariant $variant) {
            $variant->signature = self::makeSignature($variant->only(self::COLUMN_KEYS) + [
                'variant_attrs' => $variant->variant_attrs,
            ]);
        });
    }

    /**
     * Huella estable de una combinación técnica (insensible a mayúsculas/espacios/orden).
     */
    public static function makeSignature(array $data): string
    {
        $normalize = fn ($v) => is_string($v) ? Str::lower(trim($v)) : $v;

        $parts = [];
        foreach (self::COLUMN_KEYS as $key) {
            $value = $normalize($data[$key] ?? null);
            $parts[$key] = $value === '' ? null : $value;
        }

        $attrs = collect($data['variant_attrs'] ?? [])
            ->map(fn ($v) => is_array($v) ? collect($v)->map($normalize)->sort()->values()->all() : $normalize($v))
            ->filter(fn ($v) => $v !== null && $v !== '' && $v !== [])
            ->sortKeys()
            ->all();

        return sha1(json_encode([$parts, $attrs]));
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function prices(): HasMany
    {
        return $this->hasMany(VariantPrice::class, 'variant_id');
    }

    public function units(): HasMany
    {
        return $this->hasMany(InventoryUnit::class, 'variant_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Precio de lista para un CAT y moneda (null si aún no fue fijado).
     */
    public function priceForGrade(string $grade, string $currency = 'BOB'): ?float
    {
        $grade = strtoupper($grade);
        $currency = strtoupper($currency ?: 'BOB');

        if ($this->relationLoaded('prices')) {
            $price = $this->prices->first(
                fn (VariantPrice $p) => strtoupper($p->grade) === $grade
                    && strtoupper($p->currency ?: 'BOB') === $currency
            );
        } else {
            $price = $this->prices()
                ->where('grade', $grade)
                ->where('currency', $currency)
                ->first();
        }

        return $price?->price;
    }
}
