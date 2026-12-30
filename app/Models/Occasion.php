<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Occasion extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_featured' => 'boolean',
            'is_active' => 'boolean',
            'holiday_package_seed_version' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class)->orderBy('name');
    }

    public function packages(): BelongsToMany
    {
        return $this->belongsToMany(SurprisePackage::class, 'occasion_surprise_package')
            ->where('package_type', 'gift_bundle')
            ->orderBy('price_etb');
    }

    public function artists(): BelongsToMany
    {
        return $this->belongsToMany(Artist::class, 'occasion_artist')->orderBy('name');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeFeatured(Builder $query): Builder
    {
        return $query->where('is_featured', true);
    }
}
