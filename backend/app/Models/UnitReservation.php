<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class UnitReservation extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'code',
        'branch_id',
        'customer_id',
        'seller_id',
        'user_id',
        'customer_name',
        'customer_document',
        'customer_phone',
        'currency',
        'total_agreed_price',
        'deposit_amount',
        'deposit_method',
        'deposit_reference',
        'reserved_date',
        'expires_at',
        'status',
        'converted_sale_id',
        'refund_amount',
        'refund_method',
        'refund_date',
        'cancelled_at',
        'cancelled_by',
        'cancel_reason',
        'notes',
    ];

    protected $appends = [
        'balance_due',
        'is_expired',
    ];

    protected function casts(): array
    {
        return [
            'reserved_date' => 'date:Y-m-d',
            'expires_at' => 'date:Y-m-d',
            'refund_date' => 'date:Y-m-d',
            'cancelled_at' => 'datetime',
            'total_agreed_price' => 'float',
            'deposit_amount' => 'float',
            'refund_amount' => 'float',
        ];
    }

    public function getBalanceDueAttribute(): float
    {
        return round(max(0, (float) $this->total_agreed_price - (float) $this->deposit_amount), 2);
    }

    public function getIsExpiredAttribute(): bool
    {
        if ($this->status !== 'ACTIVA' || ! $this->expires_at) {
            return false;
        }

        return $this->expires_at->toDateString() < now()->toDateString();
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function convertedSale(): BelongsTo
    {
        return $this->belongsTo(Sale::class, 'converted_sale_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(UnitReservationItem::class, 'reservation_id');
    }
}
