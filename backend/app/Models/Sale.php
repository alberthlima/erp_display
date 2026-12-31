<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Sale extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'code',
        'branch_id',
        'user_id',
        'seller_id',
        'source_return_id',
        'warranty_claim_id',
        'reservation_id',
        'customer_id',
        'sale_date',
        'currency',
        'customer_name',
        'customer_document',
        'customer_phone',
        'requires_invoice',
        'invoice_tax_id',
        'invoice_business_name',
        'invoice_email',
        'payment_method',
        'payment_reference',
        'payment_breakdown',
        'subtotal',
        'discount',
        'credit_note_amount',
        'reservation_deposit_amount',
        'total',
        'status',
        'notes',
        'cancelled_at',
        'cancelled_by',
        'cancel_reason',
    ];

    protected function casts(): array
    {
        return [
            'sale_date' => 'date:Y-m-d',
            'requires_invoice' => 'boolean',
            'payment_breakdown' => 'array',
            'subtotal' => 'float',
            'discount' => 'float',
            'credit_note_amount' => 'float',
            'reservation_deposit_amount' => 'float',
            'total' => 'float',
            'cancelled_at' => 'datetime',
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

    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    public function sourceReturn(): BelongsTo
    {
        return $this->belongsTo(SaleReturn::class, 'source_return_id');
    }

    public function warrantyClaim(): BelongsTo
    {
        return $this->belongsTo(WarrantyClaim::class, 'warranty_claim_id');
    }

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(UnitReservation::class, 'reservation_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }

    public function returns(): HasMany
    {
        return $this->hasMany(SaleReturn::class);
    }

    public function currencySymbol(): string
    {
        return strtoupper((string) $this->currency) === 'PEN' ? 'S/' : 'Bs.';
    }
}
