<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryExitUnit extends Model
{
    use HasFactory;

    protected $fillable = [
        'exit_id',
        'inventory_unit_id',
        'previous_status',
        'sale_price',
        'warranty_months',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'sale_price' => 'float',
            'warranty_months' => 'integer',
        ];
    }

    public function exit(): BelongsTo
    {
        return $this->belongsTo(InventoryExit::class, 'exit_id');
    }

    public function inventoryUnit(): BelongsTo
    {
        return $this->belongsTo(InventoryUnit::class);
    }
}
