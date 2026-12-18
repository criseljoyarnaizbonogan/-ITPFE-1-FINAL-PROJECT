<?php
declare(strict_types=1);

namespace App\Patterns\Behavioral;

final class PickupFeeStrategy implements DeliveryFeeStrategy
{
    public function calculate(float $subtotal, ?float $distanceKm): float
    {
        return 0.0;
    }

    public function describe(): string
    {
        return 'Pickup: no delivery fee';
    }
}
