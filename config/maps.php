<?php

return [
    'storefront_location_enabled' => env('STOREFRONT_LOCATION_MAP_ENABLED', true),
    'tile_url' => env('MAP_TILE_URL', 'https://tile.openstreetmap.org/{z}/{x}/{y}.png'),
    'iran_boundary_file' => public_path('data/iran-country-boundary.geojson'),
];
