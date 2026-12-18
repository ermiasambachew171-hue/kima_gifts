<?php

namespace App\Support;

use App\Models\Order;
use Illuminate\Http\Request;

class OrderAccess
{
    public static function allows(Request $request, Order $order, ?string $email = null, ?string $phone = null): bool
    {
        if ($request->user() && $order->user_id && (int) $order->user_id === (int) $request->user()->id) {
            return true;
        }
        if ($request->hasSession()
            && (int) $request->session()->get('kima_order_access') === (int) $order->id) {
            return true;
        }
        if (filled($email) && hash_equals(strtolower(trim($order->buyer_email)), strtolower(trim($email)))) {
            return true;
        }

        $expectedPhone = self::normalizePhone($order->buyer_phone);
        $providedPhone = self::normalizePhone((string) $phone);

        return strlen($expectedPhone) >= 7 && strlen($providedPhone) >= 7
            && hash_equals($expectedPhone, $providedPhone);
    }

    private static function normalizePhone(string $phone): string
    {
        return preg_replace('/\D+/', '', $phone) ?? '';
    }

    public static function grant(Request $request, Order $order): void
    {
        $request->session()->put('kima_order_access', $order->id);
    }
}
