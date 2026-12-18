<?php

namespace App\Policies;

use App\Models\Artist;

class ArtistPolicy extends BasePolicy
{
    protected static string $model = Artist::class;
}
