<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SurprisePackage extends Model
{
    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::saving(function (SurprisePackage $package): void {
            if (! $package->requiresArtist()) {
                $package->default_artist_service_id = null;
            }
        });
    }

    protected function casts(): array
    {
        return [
            'occasion_services' => 'array',
            'occasion_services_am' => 'array',
            'is_popular' => 'boolean',
            'is_active' => 'boolean',
            'price_etb' => 'decimal:2',
            'price_usd' => 'decimal:2',
            'delivery_fee_etb' => 'decimal:2',
            'delivery_fee_usd' => 'decimal:2',
        ];
    }

    public function defaultArtistService(): BelongsTo
    {
        return $this->belongsTo(ArtistService::class, 'default_artist_service_id');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function serviceOrders(): HasMany
    {
        return $this->hasMany(Order::class, 'service_package_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(SurprisePackageItem::class);
    }

    public function occasions(): BelongsToMany
    {
        return $this->belongsToMany(Occasion::class, 'occasion_surprise_package')->orderBy('sort_order');
    }

    public function requiresArtist(): bool
    {
        return $this->package_type === 'service_tier'
            && in_array($this->tier_level, ['vip', 'vvip'], true);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeGiftBundles(Builder $query): Builder
    {
        return $query->where('package_type', 'gift_bundle');
    }

    public function scopeServiceTiers(Builder $query): Builder
    {
        return $query->where('package_type', 'service_tier');
    }
}
