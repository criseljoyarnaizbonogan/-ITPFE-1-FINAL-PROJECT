<?php
declare(strict_types=1);

namespace App\Patterns\Behavioral;

use App\Core\HttpException;

/**
 * BEHAVIORAL PATTERN: State.
 * Holds the allowed order transitions and which roles may perform them.
 * Used by OrderService::changeStatus() so a posted status string is never trusted directly.
 *
 *   pending -> seller_confirmed -> preparing -> ready_for_pickup
 *   pending -> seller_rejected
 *   ready_for_pickup -> out_for_delivery -> completed   (delivery orders)
 *   ready_for_pickup -> completed                        (pickup orders)
 *   pending/seller_confirmed/preparing -> cancelled
 */
final class OrderStateMachine
{
    public const LABELS = [
        'pending' => 'Pending',
        'seller_confirmed' => 'Confirmed',
        'seller_rejected' => 'Rejected',
        'preparing' => 'Preparing',
        'ready_for_pickup' => 'Ready for Pickup',
        'out_for_delivery' => 'Out for Delivery',
        'completed' => 'Completed',
        'cancelled' => 'Cancelled',
    ];

    /** from => [to => roles allowed] */
    private const TRANSITIONS = [
        'pending' => [
            'seller_confirmed' => ['seller', 'admin'],
            'seller_rejected' => ['seller', 'admin'],
            'cancelled' => ['customer', 'seller', 'admin'],
        ],
        'seller_confirmed' => [
            'preparing' => ['seller', 'admin'],
            'cancelled' => ['seller', 'admin'],
        ],
        'preparing' => [
            'ready_for_pickup' => ['seller', 'admin'],
            'cancelled' => ['seller', 'admin'],
        ],
        'ready_for_pickup' => [
            'out_for_delivery' => ['delivery', 'admin'],
            'completed' => ['seller', 'admin'], // pickup orders only (checked below)
        ],
        'out_for_delivery' => [
            'completed' => ['delivery', 'admin'],
            'ready_for_pickup' => ['delivery', 'admin'], // failed attempt returns the order
        ],
        'completed' => [],
        'seller_rejected' => [],
        'cancelled' => [],
    ];

    public static function allowedNext(string $from, string $role, string $fulfillment): array
    {
        $next = [];
        foreach (self::TRANSITIONS[$from] ?? [] as $to => $roles) {
            if (in_array($role, $roles, true) && self::fulfillmentAllows($from, $to, $fulfillment)) {
                $next[] = $to;
            }
        }
        return $next;
    }

    public static function assertCanTransition(string $from, string $to, string $role, string $fulfillment): void
    {
        if (!isset(self::LABELS[$to])) {
            throw HttpException::validation(['status' => 'Unknown order status']);
        }
        $roles = self::TRANSITIONS[$from][$to] ?? null;
        if ($roles === null || !self::fulfillmentAllows($from, $to, $fulfillment)) {
            throw new HttpException(409, sprintf('An order cannot move from "%s" to "%s"', self::LABELS[$from] ?? $from, self::LABELS[$to]));
        }
        if (!in_array($role, $roles, true)) {
            throw HttpException::forbidden('Your role cannot set this order status');
        }
    }

    public static function isTerminal(string $status): bool
    {
        return in_array($status, ['completed', 'seller_rejected', 'cancelled'], true);
    }

    public static function releasesStock(string $to): bool
    {
        return in_array($to, ['seller_rejected', 'cancelled'], true);
    }

    private static function fulfillmentAllows(string $from, string $to, string $fulfillment): bool
    {
        if ($from === 'ready_for_pickup' && $to === 'out_for_delivery') {
            return $fulfillment === 'delivery';
        }
        if ($from === 'ready_for_pickup' && $to === 'completed') {
            return $fulfillment === 'pickup';
        }
        return true;
    }
}
