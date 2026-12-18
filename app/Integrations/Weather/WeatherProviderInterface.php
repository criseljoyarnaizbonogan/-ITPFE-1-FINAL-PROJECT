<?php
declare(strict_types=1);

namespace App\Integrations\Weather;

/**
 * STRUCTURAL PATTERN: Adapter target for weather providers.
 * Weather is an operational advisory only — never the sole basis for safety or emergency decisions.
 */
interface WeatherProviderInterface
{
    /** @return array{available:bool, provider:string, summary?:string, temp_c?:float, wind_kph?:float, advisory?:?string, message?:string} */
    public function current(float $lat, float $lng): array;
}
