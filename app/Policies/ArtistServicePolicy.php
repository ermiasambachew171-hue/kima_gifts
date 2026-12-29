<?php

namespace App\Policies;

use App\Models\ArtistService;

class ArtistServicePolicy extends BasePolicy
{
    protected static string $model = ArtistService::class;
}
