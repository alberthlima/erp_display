<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CategoryGradeRule extends Model
{
    public const GRADES = ['A', 'B', 'C', 'D'];

    protected $fillable = ['category_id', 'grade', 'name', 'warranty_months', 'publish_web'];

    protected function casts(): array
    {
        return [
            'warranty_months' => 'integer',
            'publish_web' => 'boolean',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }
}
