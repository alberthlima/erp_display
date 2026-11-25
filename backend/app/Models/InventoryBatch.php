<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class InventoryBatch extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'code',
        'supplier',
        'branch_id',
        'received_by',
        'received_at',
        'expected_quantity',
        'received_quantity',
        'total_cost',
        'status',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'expected_quantity' => 'integer',
            'received_quantity' => 'integer',
            'total_cost' => 'float',
            'received_at' => 'datetime',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function units(): HasMany
    {
        return $this->hasMany(InventoryUnit::class, 'batch_id');
    }
}
