<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InventoryDamageCase extends Model
{
    protected $fillable = ['client_uuid', 'request_hash', 'branch_id', 'product_variant_id', 'sale_return_item_id', 'origin', 'status', 'stock_bucket',
        'initial_quantity', 'remaining_quantity', 'initial_cost_minor', 'carrying_value_minor', 'recoverable_value_minor', 'reason', 'notes', 'created_by', 'version'];

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function saleReturnItem(): BelongsTo
    {
        return $this->belongsTo(SaleReturnItem::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(InventoryDamageEvent::class);
    }
}
