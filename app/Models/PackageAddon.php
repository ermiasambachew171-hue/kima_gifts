<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PackageAddon extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'applicable_tiers' => 'array',
            'is_active' => 'boolean',
            'price_etb' => 'decimal:2',
            'price_usd' => 'decimal:2',
        ];
    }

    public function orderAddons(): HasMany
    {
        return $this->hasMany(OrderAddon::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function appliesTo(string $tier): bool
    {
        return in_array($tier, $this->applicable_tiers ?? [], true);
    }
}
