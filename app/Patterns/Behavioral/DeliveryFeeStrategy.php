<?php
declare(strict_types=1);

namespace App\Patterns\Behavioral;

/**
 * BEHAVIORAL PATTERN: Strategy.
 * Delivery fee computation is swappable: pickup (free), flat rate, or distance based.
 * CheckoutService picks the strategy from the fulfillment type, the DELIVERY_FEE_MODE setting
 * and whether coordinates are available.
 */
interface DeliveryFeeStrategy
{
    public function calculate(float $subtotal, ?float $distanceKm): float;

    public function describe(): string;
}
