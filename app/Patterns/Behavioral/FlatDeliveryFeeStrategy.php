<?php
declare(strict_types=1);

namespace App\Patterns\Behavioral;

final class FlatDeliveryFeeStrategy implements DeliveryFeeStrategy
{
    public function __construct(private readonly float $fee)
    {
    }

    public function calculate(float $subtotal, ?float $distanceKm): float
    {
        return $this->fee;
    }

    public function describe(): string
    {
        return sprintf('Flat delivery fee of ₱%.2f', $this->fee);
    }
}
