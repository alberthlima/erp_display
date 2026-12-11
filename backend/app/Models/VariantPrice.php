<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VariantPrice extends Model
{
    public const GRADES = ['A', 'B', 'C', 'D'];

    public const CURRENCIES = ['BOB', 'PEN'];

    protected $fillable = ['variant_id', 'grade', 'currency', 'price'];

    protected function casts(): array
    {
        return ['price' => 'float'];
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id');
    }
}
