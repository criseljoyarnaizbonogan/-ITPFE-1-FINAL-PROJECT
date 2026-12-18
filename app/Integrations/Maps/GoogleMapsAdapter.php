<?php
declare(strict_types=1);

namespace App\Integrations\Maps;

use App\Config\Env;
use App\Integrations\HttpClient;

/** Google Maps Geocoding adapter (MAPS_PROVIDER=google + GOOGLE_MAPS_KEY). The key stays server-side. */
final class GoogleMapsAdapter implements MapsProviderInterface
{
    use HaversineDistance;

    public function name(): string
    {
        return 'google';
    }

    public function geocode(string $address): ?array
    {
        $url = 'https://maps.googleapis.com/maps/api/geocode/json?' . http_build_query([
            'address' => $address, 'region' => 'ph', 'key' => Env::get('GOOGLE_MAPS_KEY'),
        ]);
        $res = HttpClient::request('GET', $url);
        $hit = $res['json']['results'][0] ?? null;
        if (!$hit) {
            return null;
        }
        return [
            'lat' => (float) $hit['geometry']['location']['lat'],
            'lng' => (float) $hit['geometry']['location']['lng'],
            'display_name' => (string) $hit['formatted_address'],
        ];
    }
}
