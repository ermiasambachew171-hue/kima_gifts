<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductAttributeOption extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['extra_price_etb' => 'decimal:2', 'extra_price_usd' => 'decimal:2'];
    }

    public function attribute(): BelongsTo
    {
        return $this->belongsTo(ProductAttribute::class, 'product_attribute_id');
    }
}
