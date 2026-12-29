<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class SaleReturn extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'code',
        'source_type',
        'sale_id',
        'inventory_exit_id',
        'warranty_claim_id',
        'branch_id',
        'user_id',
        'return_date',
        'currency',
        'customer_name',
        'customer_document',
        'customer_phone',
        'refund_method',
        'refund_reference',
        'refund_amount',
        'reason',
        'notes',
        'status',
        'consumed_by_sale_id',
    ];

    protected function casts(): array
    {
        return [
            'return_date' => 'date:Y-m-d',
            'refund_amount' => 'float',
        ];
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function inventoryExit(): BelongsTo
    {
        return $this->belongsTo(InventoryExit::class);
    }

    public function warrantyClaim(): BelongsTo
    {
        return $this->belongsTo(WarrantyClaim::class, 'warranty_claim_id');
    }

    public function consumedBySale(): BelongsTo
    {
        return $this->belongsTo(Sale::class, 'consumed_by_sale_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(SaleReturnItem::class);
    }

    public function currencySymbol(): string
    {
        return strtoupper((string) $this->currency) === 'PEN' ? 'S/' : 'Bs.';
    }
}
