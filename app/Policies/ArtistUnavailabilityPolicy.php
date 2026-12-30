<?php

namespace App\Policies;

use App\Models\ArtistUnavailability;

class ArtistUnavailabilityPolicy extends BasePolicy
{
    protected static string $model = ArtistUnavailability::class;

    protected static function subject(): string
    {
        return 'artist';
    }
}
