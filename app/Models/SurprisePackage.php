<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SurprisePackage extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'included_services' => 'array',
            'included_services_am' => 'array',
            'requires_artist' => 'boolean',
            'is_popular' => 'boolean',
            'is_active' => 'boolean',
            'price_etb' => 'decimal:2',
            'price_usd' => 'decimal:2',
        ];
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
