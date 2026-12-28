<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class InventoryExit extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'code',
        'branch_id',
        'user_id',
        'type',
        'exit_date',
        'client_name',
        'client_document',
        'client_phone',
        'total_amount',
        'status',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'exit_date' => 'date:Y-m-d',
            'total_amount' => 'float',
        ];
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
        return $this->hasMany(InventoryExitUnit::class, 'exit_id');
    }

    public function returns(): HasMany
    {
        return $this->hasMany(SaleReturn::class, 'inventory_exit_id');
    }
}
