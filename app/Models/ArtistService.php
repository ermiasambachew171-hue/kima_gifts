<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ArtistService extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function offers(): HasMany
    {
        return $this->hasMany(ArtistServiceOffer::class);
    }

    public function defaultForPackages(): HasMany
    {
        return $this->hasMany(SurprisePackage::class, 'default_artist_service_id');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'artist_service_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
