<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VariantPrice extends Model
{
    public const GRADES = ['A', 'B', 'C', 'D'];

    protected $fillable = ['variant_id', 'grade', 'price'];

    protected function casts(): array
    {
        return ['price' => 'float'];
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id');
    }
}
