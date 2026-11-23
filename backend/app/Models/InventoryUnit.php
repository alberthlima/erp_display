<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class InventoryUnit extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'product_id',
        'variant_id',
        'branch_id',
        'serial',
        'serial_tapa',
        'serial_alias',
        'condition_grade',
        'status',
        'defects',
        'details',
        'battery_health',
        'battery_cycles',
        'cost',
        'price_override',
        'tested_by',
        'tested_at',
        'approved_by',
        'approved_at',
        'is_approved',
    ];

    protected function casts(): array
    {
        return [
            'defects' => 'array',
            'battery_health' => 'integer',
            'battery_cycles' => 'integer',
            'cost' => 'float',
            'price_override' => 'float',
            'is_approved' => 'boolean',
            'tested_at' => 'datetime',
            'approved_at' => 'datetime',
        ];
    }

    /**
     * Ficha Técnica (Modelo Master / Chasis).
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * Variante de Hardware y Grado asignada.
     */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id');
    }

    /**
     * Sucursal o Almacén físico donde se encuentra la unidad.
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * Técnico que realizó el testeo físico.
     */
    public function tester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'tested_by');
    }

    /**
     * Supervisor (Wendy) que aprobó la calidad del equipo.
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * Scope para unidades listas para la venta.
     */
    public function scopeAvailable(Builder $query): Builder
    {
        return $query->whereIn('status', ['DISPONIBLE', 'DISPONIBLE_CON_DETALLE']);
    }

    /**
     * Scope por almacén o sucursal.
     */
    public function scopeInBranch(Builder $query, int $branchId): Builder
    {
        return $query->where('branch_id', $branchId);
    }

    /**
     * Scope por condición estética (CAT A, B, C, D).
     */
    public function scopeGrade(Builder $query, string $grade): Builder
    {
        return $query->where('condition_grade', strtoupper($grade));
    }
}
