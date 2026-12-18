<?php
declare(strict_types=1);

namespace App\Integrations\Weather;

use App\Config\Env;

final class WeatherProviderFactory
{
    public static function make(): WeatherProviderInterface
    {
        return Env::get('WEATHER_API_KEY') ? new OpenWeatherAdapter() : new UnavailableWeatherProvider();
    }
}
