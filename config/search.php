<?php

return [
    // Select the catalog query interpreter through the container boundary.
    'engine' => env('SEARCH_ENGINE', 'mysql'),
];
