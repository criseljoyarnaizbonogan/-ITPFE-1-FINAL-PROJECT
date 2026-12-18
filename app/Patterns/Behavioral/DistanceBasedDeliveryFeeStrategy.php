<?php
declare(strict_types=1);

namespace App\Patterns\Behavioral;

final class DistanceBasedDeliveryFeeStrategy implements DeliveryFeeStrategy
{
    public function __construct(
        private readonly float $base,
        private readonly float $perKm,
        private readonly float $maxKm
    ) {
    }

    public function calculate(float $subtotal, ?float $distanceKm): float
    {
        $km = max(0.0, (float) $distanceKm);
        if ($km > $this->maxKm) {
            throw new \App\Core\HttpException(422, sprintf('Delivery address is %.1f km away, outside the %.0f km service area', $km, $this->maxKm), ['address' => 'Outside the delivery service area']);
        }
        return round($this->base + $this->perKm * ceil($km), 2);
    }

    public function describe(): string
    {
        return sprintf('₱%.2f base + ₱%.2f per km', $this->base, $this->perKm);
    }
}
