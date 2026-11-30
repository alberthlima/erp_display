<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UnitGradeHistory extends Model
{
    use HasFactory;

    protected $table = 'unit_grade_history';

    protected $fillable = [
        'inventory_unit_id',
        'from_grade',
        'to_grade',
        'reason',
        'user_id',
    ];

    public function unit(): BelongsTo
    {
        return $this->belongsTo(InventoryUnit::class, 'inventory_unit_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
