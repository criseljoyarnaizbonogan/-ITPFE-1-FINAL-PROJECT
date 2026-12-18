<?php
declare(strict_types=1);

namespace App\Integrations\Weather;

use App\Config\Env;
use App\Integrations\HttpClient;

final class OpenWeatherAdapter implements WeatherProviderInterface
{
    public function current(float $lat, float $lng): array
    {
        $url = 'https://api.openweathermap.org/data/2.5/weather?' . http_build_query([
            'lat' => $lat, 'lon' => $lng, 'units' => 'metric', 'appid' => Env::get('WEATHER_API_KEY'),
        ]);
        $j = HttpClient::request('GET', $url)['json'] ?? [];
        $windKph = round(((float) ($j['wind']['speed'] ?? 0)) * 3.6, 1);
        $main = (string) ($j['weather'][0]['main'] ?? '');
        $advisory = null;
        if ($windKph >= 40 || in_array($main, ['Thunderstorm', 'Squall', 'Tornado'], true)) {
            $advisory = 'Strong winds or storms reported. Deliveries and supply may be delayed; check official PAGASA advisories.';
        } elseif ($main === 'Rain') {
            $advisory = 'Rain in the service area. Riders may arrive later than scheduled.';
        }
        return [
            'available' => true,
            'provider' => 'openweather',
            'summary' => ucfirst((string) ($j['weather'][0]['description'] ?? $main)),
            'temp_c' => round((float) ($j['main']['temp'] ?? 0), 1),
            'wind_kph' => $windKph,
            'advisory' => $advisory,
        ];
    }
}
