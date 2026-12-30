<?php

namespace App\Models;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

class Artist extends Model
{
    protected $guarded = ['id'];

    /** Legacy migration/seed snapshot only; new quotes use serviceOffers. */
    protected $attributes = [
        'available_services' => '[]',
    ];

    protected function casts(): array
    {
        return [
            'available_services' => 'array',
            'available_services_am' => 'array',
            'is_available' => 'boolean',
            'is_featured' => 'boolean',
            'participation_fee_etb' => 'decimal:2',
            'participation_fee_usd' => 'decimal:2',
        ];
    }

    public function unavailabilities(): HasMany
    {
        return $this->hasMany(ArtistUnavailability::class);
    }

    public function serviceOffers(): HasMany
    {
        return $this->hasMany(ArtistServiceOffer::class);
    }

    public function artistServices(): BelongsToMany
    {
        return $this->belongsToMany(ArtistService::class, 'artist_service_offers')
            ->withPivot(['id', 'price_etb', 'price_usd', 'sort_order', 'is_active'])
            ->withTimestamps();
    }

    public function occasions(): BelongsToMany
    {
        return $this->belongsToMany(Occasion::class, 'occasion_artist')->orderBy('sort_order');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function showcases(): HasMany
    {
        return $this->hasMany(TestimonialShowcase::class);
    }

    public function scopeAvailable(Builder $query): Builder
    {
        return $query->where('is_available', true);
    }

    public function isAvailableOn(DateTimeInterface|string $date): bool
    {
        if (! $this->is_available) {
            return false;
        }

        $date = $date instanceof DateTimeInterface
            ? Carbon::instance($date)->toDateString()
            : Carbon::parse($date)->toDateString();

        return ! $this->unavailabilities()->whereDate('unavailable_date', $date)->exists()
            && ! $this->orders()
                ->whereDate('delivery_date', $date)
                ->whereIn('artist_booking_status', ['pending', 'confirmed'])
                ->where('status', '!=', 'cancelled')
                ->exists();
    }

    public function avatarUrl(): ?string
    {
        if (! $this->avatar_path) {
            return null;
        }

        return str_starts_with($this->avatar_path, '/')
            ? $this->avatar_path
            : Storage::disk('public')->url($this->avatar_path);
    }
}
