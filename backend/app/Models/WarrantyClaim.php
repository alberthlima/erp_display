<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class WarrantyClaim extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'code',
        'inventory_unit_id',
        'source_type',
        'sale_id',
        'inventory_exit_id',
        'received_branch_id',
        'current_branch_id',
        'received_by',
        'technician_id',
        'delivered_by',
        'received_date',
        'sale_date',
        'warranty_months',
        'battery_warranty_months',
        'warranty_expires_at',
        'is_within_warranty',
        'claim_type',
        'customer_name',
        'customer_document',
        'customer_phone',
        'reported_issue',
        'accessories_received',
        'physical_condition',
        'status',
        'coverage_decision',
        'diagnosis',
        'repair_work',
        'resolution_notes',
        'service_cost',
        'currency',
        'payment_method',
        'payment_reference',
        'replacement_unit_id',
        'defective_unit_final_status',
        'diagnosed_at',
        'repaired_at',
        'delivered_date',
        'delivered_at',
    ];

    protected function casts(): array
    {
        return [
            'received_date' => 'date:Y-m-d',
            'sale_date' => 'date:Y-m-d',
            'warranty_expires_at' => 'date:Y-m-d',
            'delivered_date' => 'date:Y-m-d',
            'is_within_warranty' => 'boolean',
            'service_cost' => 'float',
            'warranty_months' => 'integer',
            'battery_warranty_months' => 'integer',
            'diagnosed_at' => 'datetime',
            'repaired_at' => 'datetime',
            'delivered_at' => 'datetime',
        ];
    }

    public function inventoryUnit(): BelongsTo
    {
        return $this->belongsTo(InventoryUnit::class);
    }

    public function replacementUnit(): BelongsTo
    {
        return $this->belongsTo(InventoryUnit::class, 'replacement_unit_id');
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function inventoryExit(): BelongsTo
    {
        return $this->belongsTo(InventoryExit::class);
    }

    public function receivedBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'received_branch_id');
    }

    public function currentBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'current_branch_id');
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(User::class, 'technician_id');
    }

    public function deliverer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'delivered_by');
    }

    public function saleReturn(): HasOne
    {
        return $this->hasOne(SaleReturn::class, 'warranty_claim_id');
    }

    public function upgradeSale(): HasOne
    {
        return $this->hasOne(Sale::class, 'warranty_claim_id');
    }
}
