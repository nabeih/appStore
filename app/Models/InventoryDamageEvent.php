<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryDamageEvent extends Model
{
    protected $fillable = ['client_uuid', 'request_hash', 'inventory_damage_case_id', 'action', 'supplier_id', 'quantity', 'cost_minor', 'recoverable_minor',
        'from_bucket', 'to_bucket', 'transaction_date', 'reason', 'notes', 'created_by', 'reversal_of_id'];

    protected function casts(): array
    {
        return ['transaction_date' => 'date'];
    }

    public function damageCase(): BelongsTo
    {
        return $this->belongsTo(InventoryDamageCase::class, 'inventory_damage_case_id');
    }

    public function reversalOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversal_of_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }
}
