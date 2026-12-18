<?php
declare(strict_types=1);

namespace App\Integrations\Maps;

/**
 * STRUCTURAL PATTERN: Adapter target.
 * The app calls geocode() and distanceInKm() without knowing which map provider is active.
 */
interface MapsProviderInterface
{
    public function name(): string;

    /** @return array{lat:float,lng:float,display_name:string}|null */
    public function geocode(string $address): ?array;

    public function distanceInKm(float $lat1, float $lng1, float $lat2, float $lng2): float;
}
