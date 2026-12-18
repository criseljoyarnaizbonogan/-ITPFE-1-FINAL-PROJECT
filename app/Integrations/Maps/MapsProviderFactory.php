<?php
declare(strict_types=1);

namespace App\Integrations\Maps;

use App\Config\Env;

final class MapsProviderFactory
{
    public static function make(): MapsProviderInterface
    {
        return Env::get('MAPS_PROVIDER') === 'google' && Env::get('GOOGLE_MAPS_KEY')
            ? new GoogleMapsAdapter()
            : new OpenStreetMapAdapter();
    }
}
