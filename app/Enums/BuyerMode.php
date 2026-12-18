<?php

namespace App\Enums;

enum BuyerMode: string
{
    case Diaspora = 'diaspora';
    case Local = 'local';
}
