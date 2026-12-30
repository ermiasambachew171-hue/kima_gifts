<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ArtistUnavailability extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['unavailable_date' => 'date'];
    }

    public function artist(): BelongsTo
    {
        return $this->belongsTo(Artist::class);
    }
}
