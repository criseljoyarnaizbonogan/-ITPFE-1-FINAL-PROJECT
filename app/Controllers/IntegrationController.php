<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Config\Env;
use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Integrations\Maps\MapsProviderFactory;
use App\Integrations\Weather\WeatherProviderFactory;

/** Server-side proxies for external APIs. Private keys never reach the browser. */
final class IntegrationController
{
    public function weather(Request $r): never
    {
        Auth::require($r);
        $data = Validator::validate($r->query, ['lat' => 'numeric|min:-90|max:90', 'lng' => 'numeric|min:-180|max:180']);
        $lat = (float) ($data['lat'] ?? Env::get('SERVICE_AREA_LAT', '6.9551'));
        $lng = (float) ($data['lng'] ?? Env::get('SERVICE_AREA_LNG', '126.2166'));
        try {
            $w = WeatherProviderFactory::make()->current($lat, $lng);
        } catch (\Throwable $e) {
            error_log('Weather API failed: ' . $e->getMessage());
            $w = ['available' => false, 'provider' => 'openweather', 'message' => 'Weather service is temporarily unavailable.'];
        }
        $w['note'] = 'Operational advisory only. Not for fishing, safety or emergency decisions; follow official PAGASA advisories.';
        $w['area'] = Env::get('SERVICE_AREA_NAME', 'Mati City, Davao Oriental');
        Response::json($w);
    }

    public function geocode(Request $r): never
    {
        Auth::require($r);
        $data = Validator::validate($r->query, ['address' => 'required|string|minlen:4|max:300']);
        $maps = MapsProviderFactory::make();
        try {
            $hit = $maps->geocode($data['address']);
        } catch (\Throwable $e) {
            error_log('Geocoding failed: ' . $e->getMessage());
            throw new HttpException(502, 'The map service is unavailable. You can drop the pin on the map manually.');
        }
        if (!$hit) {
            throw HttpException::notFound('Address not found. Try adding the barangay and city, or drop the pin manually.');
        }
        Response::json($hit + ['provider' => $maps->name()]);
    }

    /** Public, non-secret settings the frontend needs. */
    public function config(Request $r): never
    {
        Response::json([
            'service_area' => [
                'name' => Env::get('SERVICE_AREA_NAME', 'Mati City, Davao Oriental'),
                'lat' => (float) Env::get('SERVICE_AREA_LAT', '6.9551'),
                'lng' => (float) Env::get('SERVICE_AREA_LNG', '126.2166'),
            ],
            'payment_mode' => Env::get('PAYMENT_MODE', 'simulated'),
            'maps_provider' => MapsProviderFactory::make()->name(),
            'support' => [
                'email' => Env::get('SUPPORT_EMAIL', 'support@isdadiretso.test'),
                'phone' => Env::get('SUPPORT_PHONE', '0917 000 0000'),
                'hours' => Env::get('SUPPORT_HOURS', 'Mon–Sat, 6:00 AM – 6:00 PM'),
            ],
        ]);
    }
}
