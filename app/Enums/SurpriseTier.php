<?php

namespace App\Enums;

enum SurpriseTier: string
{
    case Standard = 'standard';
    case Vip = 'vip';
    case Vvip = 'vvip';

    public function label(): string
    {
        return match ($this) {
            self::Standard => 'Standard',
            self::Vip => 'VIP',
            self::Vvip => 'VVIP',
        };
    }
}
