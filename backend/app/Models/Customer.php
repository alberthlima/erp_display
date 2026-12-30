<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Customer extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'document_type',
        'document_number',
        'document_complement',
        'document_extension',
        'full_name',
        'phone',
        'email',
        'country',
        'city',
        'address',
        'customer_type',
        'requires_invoice',
        'tax_id',
        'business_name',
        'tax_email',
        'notes',
        'is_active',
        'created_by',
    ];

    protected $appends = [
        'formatted_document',
    ];

    protected function casts(): array
    {
        return [
            'requires_invoice' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public static function normalizeDocumentNumber(?string $value): string
    {
        if ($value === null) {
            return '';
        }

        return strtoupper(preg_replace('/\s+/', '', trim($value)) ?? '');
    }

    public static function normalizeComplement(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $clean = strtoupper(preg_replace('/\s+/', '', trim($value)) ?? '');

        return $clean !== '' ? $clean : null;
    }

    public static function normalizeExtension(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $clean = strtoupper(preg_replace('/\s+/', '', trim($value)) ?? '');

        return $clean !== '' ? $clean : null;
    }

    public function getFormattedDocumentAttribute(): string
    {
        $doc = trim((string) ($this->document_number ?? ''));
        if ($doc === '') {
            return '';
        }

        if (! empty($this->document_complement)) {
            $doc .= '-' . trim((string) $this->document_complement);
        }

        if (! empty($this->document_extension)) {
            $doc .= ' ' . trim((string) $this->document_extension);
        }

        return $doc;
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $query;
        }

        $like = "%{$term}%";
        $op = $query->getConnection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';

        return $query->where(function (Builder $sq) use ($like, $op) {
            $sq->where('document_number', $op, $like)
                ->orWhere('tax_id', $op, $like)
                ->orWhere('full_name', $op, $like)
                ->orWhere('business_name', $op, $like)
                ->orWhere('phone', $op, $like)
                ->orWhere('email', $op, $like);
        });
    }

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
