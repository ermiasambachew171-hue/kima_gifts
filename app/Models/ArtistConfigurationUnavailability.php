<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class ArtistConfigurationUnavailability extends Model
{
    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::saving(function (self $rule): void {
            $rule->validateConfiguration();
        });
    }

    protected function casts(): array
    {
        return ['unavailable_date' => 'date'];
    }

    /** Validate the portable IDs even when this model is written outside Filament. */
    public function validateConfiguration(): void
    {
        self::validateConfigurationData($this->attributes, (int) $this->artist_id, $this->exists ? $this->getKey() : null);
    }

    /** @param array<string, mixed> $data */
    public static function validateConfigurationData(array $data, int $artistId, int|string|null $ignoreId = null): void
    {
        $bundleId = (int) ($data['surprise_package_id'] ?? 0);
        $tierId = (int) ($data['service_package_id'] ?? 0);
        $serviceId = (int) ($data['artist_service_id'] ?? 0);
        $errors = [];

        $bundle = SurprisePackage::active()->giftBundles()->find($bundleId);
        if (! $bundle) {
            $errors['surprise_package_id'] = 'Choose an active gift bundle.';
        }
        $tier = SurprisePackage::active()->serviceTiers()
            ->whereIn('tier_level', ['vip', 'vvip'])->find($tierId);
        if (! $tier) {
            $errors['service_package_id'] = 'Choose an active VIP or VVIP service tier.';
        }
        $offered = ArtistService::active()->whereKey($serviceId)->whereHas(
            'offers',
            fn ($query) => $query->where('artist_id', $artistId)->where('is_active', true),
        )->exists();
        if (! $artistId || ! $offered) {
            $errors['artist_service_id'] = 'Choose an active service offered by this artist.';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $date = $data['unavailable_date'] ?? null;
        if (! is_string($date) && ! $date instanceof \DateTimeInterface) {
            throw ValidationException::withMessages(['unavailable_date' => 'Choose a valid unavailable date.']);
        }
        try {
            $date = Carbon::parse($date)->toDateString();
        } catch (\Throwable) {
            throw ValidationException::withMessages(['unavailable_date' => 'Choose a valid unavailable date.']);
        }
        $duplicate = self::query()
            ->where('artist_id', $artistId)
            ->whereDate('unavailable_date', $date)
            ->where('surprise_package_id', $bundleId)
            ->where('service_package_id', $tierId)
            ->where('artist_service_id', $serviceId)
            ->when($ignoreId !== null, fn ($query) => $query->whereKeyNot($ignoreId))
            ->exists();
        if ($duplicate) {
            throw ValidationException::withMessages([
                'unavailable_date' => 'This exact bundle, tier, artist service, and date already has an unavailable rule.',
            ]);
        }
    }

    public function artist(): BelongsTo
    {
        return $this->belongsTo(Artist::class);
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(SurprisePackage::class, 'surprise_package_id');
    }

    public function servicePackage(): BelongsTo
    {
        return $this->belongsTo(SurprisePackage::class, 'service_package_id');
    }

    public function artistService(): BelongsTo
    {
        return $this->belongsTo(ArtistService::class, 'artist_service_id');
    }
}
