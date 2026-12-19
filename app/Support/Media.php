<?php

namespace App\Support;

use App\Models\Order;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

class Media
{
    public static function url(?string $path): ?string
    {
        if (blank($path)) {
            return null;
        }

        if (filter_var($path, FILTER_VALIDATE_URL) || str_starts_with($path, 'data:')) {
            return $path;
        }

        if (str_starts_with($path, '/')) {
            return asset(ltrim($path, '/'));
        }

        return Storage::disk('public')->url($path);
    }

    public static function proofUrl(Order $order, ?string $path): ?string
    {
        if (blank($path) || ! in_array($path, $order->proof_media_paths ?? [], true)) {
            return null;
        }

        return URL::temporarySignedRoute('orders.proof-media', now()->addHour(), [
            'order' => $order->getKey(),
            'path' => $path,
        ]);
    }
}
