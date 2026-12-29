<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

class ArtistServiceOffer extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'price_etb' => 'decimal:2',
            'price_usd' => 'decimal:2',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function artist(): BelongsTo
    {
        return $this->belongsTo(Artist::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(ArtistService::class, 'artist_service_id');
    }

    public function priceFor(string $currency): float
    {
        return match (strtoupper($currency)) {
            'ETB' => (float) $this->price_etb,
            'USD' => (float) $this->price_usd,
            default => throw ValidationException::withMessages(['currency' => 'Unsupported currency.']),
        };
    }
}
