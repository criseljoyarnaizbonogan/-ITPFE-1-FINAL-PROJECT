<?php
declare(strict_types=1);

namespace App\Patterns\Behavioral;

use App\Config\Env;

final class DeliveryFeeCalculator
{
    public static function strategyFor(string $fulfillment, ?float $distanceKm): DeliveryFeeStrategy
    {
        if ($fulfillment === 'pickup') {
            return new PickupFeeStrategy();
        }
        if (Env::get('DELIVERY_FEE_MODE', 'distance') === 'distance' && $distanceKm !== null) {
            return new DistanceBasedDeliveryFeeStrategy(
                (float) Env::get('DELIVERY_BASE_FEE', '30'),
                (float) Env::get('DELIVERY_PER_KM', '8'),
                (float) Env::get('DELIVERY_MAX_KM', '25')
            );
        }
        return new FlatDeliveryFeeStrategy((float) Env::get('DELIVERY_FLAT_FEE', '50'));
    }
}
