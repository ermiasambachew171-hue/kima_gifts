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

    public function configurationUnavailabilities(): HasMany
    {
        return $this->hasMany(ArtistConfigurationUnavailability::class);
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

    /** @param array{surprise_package_id?: int, service_package_id?: int, artist_service_id?: int}|null $configuration */
    public function isAvailableOn(DateTimeInterface|string $date, ?array $configuration = null): bool
    {
        if (! $this->is_available) {
            return false;
        }

        $date = $this->dateString($date);
        if ($this->unavailabilities()->whereDate('unavailable_date', $date)->exists()
            || $this->bookingConflictQuery($date)->exists()) {
            return false;
        }

        return $configuration === null || ! $this->hasConfigurationUnavailabilityOn($date, $configuration);
    }

    /** @param array{surprise_package_id?: int, service_package_id?: int, artist_service_id?: int} $configuration */
    public function hasConfigurationUnavailabilityOn(DateTimeInterface|string $date, array $configuration): bool
    {
        return $this->configurationUnavailabilityQuery($this->dateString($date), $configuration)->exists();
    }

    /**
     * Return every future blocked date for one fully resolved configuration.
     * Existing pending/confirmed orders still block the artist across bundles.
     *
     * @param array{surprise_package_id?: int, service_package_id?: int, artist_service_id?: int} $configuration
     * @return list<string>
     */
    public function unavailableDatesForConfiguration(array $configuration, DateTimeInterface|string $from): array
    {
        $from = $this->dateString($from);
        $dates = $this->unavailabilities()->whereDate('unavailable_date', '>=', $from)->pluck('unavailable_date')
            ->merge($this->configurationUnavailabilityQuery($from, $configuration, '>=')->pluck('unavailable_date'))
            ->merge($this->bookingConflictQuery($from, '>=')->pluck('delivery_date'))
            ->map(fn ($date): string => Carbon::parse($date)->toDateString())
            ->unique()->sort()->values();

        return $dates->all();
    }

    private function bookingConflictQuery(string $date, string $operator = '=')
    {
        return $this->orders()
            ->whereDate('delivery_date', $operator, $date)
            ->whereIn('artist_booking_status', ['pending', 'confirmed'])
            ->where('status', '!=', 'cancelled');
    }

    /** @param array{surprise_package_id?: int, service_package_id?: int, artist_service_id?: int} $configuration */
    private function configurationUnavailabilityQuery(string $date, array $configuration, string $operator = '=')
    {
        $ids = [
            'surprise_package_id' => (int) ($configuration['surprise_package_id'] ?? 0),
            'service_package_id' => (int) ($configuration['service_package_id'] ?? 0),
            'artist_service_id' => (int) ($configuration['artist_service_id'] ?? 0),
        ];
        if (in_array(0, $ids, true)) {
            throw new \InvalidArgumentException('An exact availability rule requires a bundle, service tier, and artist service.');
        }

        return $this->configurationUnavailabilities()
            ->whereDate('unavailable_date', $operator, $date)
            ->where($ids);
    }

    private function dateString(DateTimeInterface|string $date): string
    {
        return $date instanceof DateTimeInterface
            ? Carbon::instance($date)->toDateString()
            : Carbon::parse($date)->toDateString();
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
