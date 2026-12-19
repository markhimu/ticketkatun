<?php

namespace App\Support;

use App\Models\Order;

/**
 * Bearer secret for a guest's order (status polling, ticket page). Derived, never stored:
 * HMAC(pepper, order id). Order codes alone are not enough to read an order (no IDOR).
 */
final class OrderAccess
{
    public static function token(Order $order): string
    {
        return Base64Url::encode(substr(Pepper::raw('order-access:'.$order->id), 0, 24));
    }

    public static function check(Order $order, ?string $token): bool
    {
        return $token !== null && hash_equals(self::token($order), $token);
    }
}
