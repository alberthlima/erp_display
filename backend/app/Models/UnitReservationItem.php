<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UnitReservationItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'reservation_id',
        'inventory_unit_id',
        'previous_status',
        'agreed_price',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'agreed_price' => 'float',
        ];
    }

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(UnitReservation::class, 'reservation_id');
    }

    public function inventoryUnit(): BelongsTo
    {
        return $this->belongsTo(InventoryUnit::class);
    }
}
