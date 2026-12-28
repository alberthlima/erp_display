<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SaleItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'sale_id',
        'inventory_unit_id',
        'previous_status',
        'list_price',
        'sale_price',
        'warranty_months',
        'battery_warranty_months',
        'warranty_expires_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'list_price' => 'float',
            'sale_price' => 'float',
            'warranty_months' => 'integer',
            'battery_warranty_months' => 'integer',
            'warranty_expires_at' => 'date:Y-m-d',
        ];
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function inventoryUnit(): BelongsTo
    {
        return $this->belongsTo(InventoryUnit::class, 'inventory_unit_id');
    }
}
