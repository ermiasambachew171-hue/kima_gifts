<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

class Product extends Model
{
    use SoftDeletes;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'occasions' => 'array',
            'occasions_am' => 'array',
            'gallery' => 'array',
            'is_featured' => 'boolean',
            'is_active' => 'boolean',
            'stock_quantity' => 'integer',
            'average_rating' => 'decimal:1',
            'reviews_count' => 'integer',
            'price_etb' => 'decimal:2',
            'price_usd' => 'decimal:2',
            'discount_price_etb' => 'decimal:2',
            'discount_price_usd' => 'decimal:2',
            'procurement_cost_etb' => 'decimal:2',
            'procurement_cost_usd' => 'decimal:2',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function attributes(): HasMany
    {
        return $this->hasMany(ProductAttribute::class);
    }

    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeFeatured(Builder $query): Builder
    {
        return $query->where('is_featured', true);
    }

    public function priceFor(string $currency): float
    {
        $suffix = strtoupper($currency) === 'USD' ? 'usd' : 'etb';
        $discount = $this->{"discount_price_{$suffix}"};

        return (float) ($discount ?: $this->{"price_{$suffix}"});
    }

    public function imageUrl(): ?string
    {
        $path = $this->gallery[0] ?? null;

        if (! $path) {
            return null;
        }

        return str_starts_with($path, '/') ? $path : Storage::disk('public')->url($path);
    }
}
