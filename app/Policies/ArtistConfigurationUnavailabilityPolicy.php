<?php

namespace App\Policies;

use App\Models\ArtistConfigurationUnavailability;

class ArtistConfigurationUnavailabilityPolicy extends BasePolicy
{
    protected static string $model = ArtistConfigurationUnavailability::class;

    protected static function subject(): string
    {
        // Exact date rules are part of artist management, not a new permission.
        return 'artist';
    }
}
