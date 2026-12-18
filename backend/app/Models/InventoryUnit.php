<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class InventoryUnit extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'product_id',
        'variant_id',
        'branch_id',
        'batch_id',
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
        'assigned_to',
        'tested_at',
        'testing_started_at',
        'testing_duration_seconds',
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
            'testing_started_at' => 'datetime',
            'testing_duration_seconds' => 'integer',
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
     * Lote de importación / manifiesto de origen.
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(InventoryBatch::class, 'batch_id');
    }

    /**
     * Historial de traspasos.
     */
    public function transferUnits(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(TransferUnit::class);
    }

    /**
     * Registro de salida o venta.
     */
    public function exitUnits(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(InventoryExitUnit::class);
    }

    /**
     * Técnico que realizó el testeo físico.
     */
    public function tester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'tested_by');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function photos(): HasMany
    {
        return $this->hasMany(UnitPhoto::class, 'inventory_unit_id')->latest('id');
    }

    /**
     * Supervisor (Wendy) que aprobó la calidad del equipo.
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * Historial unificado de movimientos de stock.
     */
    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class, 'inventory_unit_id')->latest('id');
    }

    /**
     * Historial de cambios de grado estético (CAT).
     */
    public function gradeHistory(): HasMany
    {
        return $this->hasMany(UnitGradeHistory::class, 'inventory_unit_id')->latest('id');
    }

    /**
     * Moneda operativa de la sucursal donde se encuentra la unidad (BOB o PEN).
     */
    public function currency(): string
    {
        return strtoupper((string) ($this->branch?->currency ?: 'BOB'));
    }

    /**
     * Símbolo de moneda de la unidad (Bs. o S/).
     */
    public function currencySymbol(): string
    {
        return $this->currency() === 'PEN' ? 'S/' : 'Bs.';
    }

    /**
     * Precio vigente: precio manual autorizado, o el de la matriz (variante × CAT × moneda).
     */
    public function effectivePrice(): ?float
    {
        return $this->price_override ?? $this->variant?->priceForGrade($this->condition_grade, $this->currency());
    }

    /**
     * Garantía vigente según el WarrantyCalculatorService.
     */
    public function warrantyInfo(): array
    {
        $calculator = app(\App\Services\WarrantyCalculatorService::class);

        return $calculator->calculate(
            categoryId: $this->product?->category_id,
            grade: $this->condition_grade,
            price: $this->effectivePrice(),
            productId: $this->product_id
        );
    }

    /**
     * Meses de garantía de hardware para compatibilidad.
     */
    public function warrantyMonths(): int
    {
        return $this->warrantyInfo()['hardware_months'];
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
