<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IndependentDebtCollection extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'collection_date' => 'date',
            'financial_posted_at' => 'datetime',
            'reversed_at' => 'datetime',
            'amount_minor' => 'integer',
        ];
    }

    public function getNumberAttribute(): string
    {
        return 'IDC-'.str_pad((string) $this->id, 7, '0', STR_PAD_LEFT);
    }

    public function debt(): BelongsTo
    {
        return $this->belongsTo(IndependentDebt::class, 'independent_debt_id');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(FinancialAccount::class, 'financial_account_id');
    }
}
