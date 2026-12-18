<?php

namespace App\Enums;

enum ArtistBookingStatus: string
{
    case NotRequired = 'not_required';
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Declined = 'declined';

    public function label(): string
    {
        return ucfirst(str_replace('_', ' ', $this->value));
    }
}
