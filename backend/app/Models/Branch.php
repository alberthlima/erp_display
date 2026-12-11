<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Branch extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'code',
        'name',
        'type',
        'is_active',
        'allows_sales',
        'is_public',
        'city',
        'country',
        'currency',
        'zone',
        'address',
        'google_maps_url',
        'map_embed',
        'phone',
        'email',
        'facebook_url',
        'schedule_weekdays',
        'schedule_saturday',
        'schedule_sunday',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'allows_sales' => 'boolean',
            'is_public' => 'boolean',
        ];
    }

    /**
     * Scope para sucursales activas.
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope para almacenes operativos.
     */
    public function scopeWarehouses(Builder $query): Builder
    {
        return $query->where('type', 'warehouse');
    }

    /**
     * Scope para tiendas comerciales.
     */
    public function scopeStores(Builder $query): Builder
    {
        return $query->where('type', 'store');
    }

    /**
     * Scope para sucursales públicas (visibles en catálogo web).
     */
    public function scopePublic(Builder $query): Builder
    {
        return $query->where('is_public', true)->where('is_active', true);
    }

    /**
     * Símbolo de moneda de la sucursal (Bs. para Bolivia, S/ para Perú).
     */
    public function currencySymbol(): string
    {
        return strtoupper((string) ($this->currency ?: 'BOB')) === 'PEN' ? 'S/' : 'Bs.';
    }

    /**
     * Unidades serializadas que se encuentran fisicamente en esta sucursal.
     */
    public function units(): HasMany
    {
        return $this->hasMany(InventoryUnit::class);
    }
}
