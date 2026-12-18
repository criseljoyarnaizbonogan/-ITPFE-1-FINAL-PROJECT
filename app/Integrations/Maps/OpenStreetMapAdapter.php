<?php
declare(strict_types=1);

namespace App\Integrations\Maps;

use App\Integrations\HttpClient;

/** Default provider: OpenStreetMap Nominatim geocoding (no key). The browser map uses Leaflet + OSM tiles. */
final class OpenStreetMapAdapter implements MapsProviderInterface
{
    use HaversineDistance;

    public function name(): string
    {
        return 'openstreetmap';
    }

    public function geocode(string $address): ?array
    {
        $url = 'https://nominatim.openstreetmap.org/search?' . http_build_query([
            'q' => $address, 'format' => 'json', 'limit' => 1, 'countrycodes' => 'ph',
        ]);
        $res = HttpClient::request('GET', $url, ['Accept: application/json']);
        $hit = $res['json'][0] ?? null;
        return $hit ? ['lat' => (float) $hit['lat'], 'lng' => (float) $hit['lon'], 'display_name' => (string) $hit['display_name']] : null;
    }
}
