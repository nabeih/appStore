<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class IndependentDebt extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'origin_date' => 'date',
            'tracking_started_on' => 'date',
            'posting_date' => 'date',
            'reviewed_at' => 'datetime',
            'financial_posted_at' => 'datetime',
            'reversed_at' => 'datetime',
            'amount_minor' => 'integer',
        ];
    }

    public function getNumberAttribute(): string
    {
        return 'ID-'.str_pad((string) $this->id, 7, '0', STR_PAD_LEFT);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function collections(): HasMany
    {
        return $this->hasMany(IndependentDebtCollection::class);
    }
}
