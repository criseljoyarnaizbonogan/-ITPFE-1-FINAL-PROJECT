<?php
declare(strict_types=1);

namespace App\Integrations\Weather;

/** Null-object provider used when WEATHER_API_KEY is not configured. */
final class UnavailableWeatherProvider implements WeatherProviderInterface
{
    public function current(float $lat, float $lng): array
    {
        return ['available' => false, 'provider' => 'none', 'message' => 'Weather advisory is not configured (set WEATHER_API_KEY).'];
    }
}
