<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SaleReturnItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'sale_return_id',
        'inventory_unit_id',
        'sale_item_id',
        'inventory_exit_unit_id',
        'original_sale_price',
        'refund_amount',
        'return_branch_id',
        'reentry_status',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'original_sale_price' => 'float',
            'refund_amount' => 'float',
        ];
    }

    public function saleReturn(): BelongsTo
    {
        return $this->belongsTo(SaleReturn::class);
    }

    public function inventoryUnit(): BelongsTo
    {
        return $this->belongsTo(InventoryUnit::class);
    }

    public function saleItem(): BelongsTo
    {
        return $this->belongsTo(SaleItem::class);
    }

    public function inventoryExitUnit(): BelongsTo
    {
        return $this->belongsTo(InventoryExitUnit::class);
    }

    public function returnBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'return_branch_id');
    }
}
