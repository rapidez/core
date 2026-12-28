<?php

return [
    // Render listings server side with the Node render server.
    // Build it with: node_modules/.bin/vite build --config vite.config.ssr.js
    // Run it with: php artisan rapidez:ssr
    'enabled' => env('RAPIDEZ_SSR', false),

    'url' => env('RAPIDEZ_SSR_URL', 'http://127.0.0.1:13714'),

    // Seconds to wait for the render server before rendering without SSR.
    'timeout' => env('RAPIDEZ_SSR_TIMEOUT', 2),

    // Heap size in MB above which the render server stops, so Supervisor can restart it.
    'memory' => env('RAPIDEZ_SSR_MEMORY', 1024),

    // Renders that can wait for their turn, more are refused and rendered without SSR.
    'queue' => env('RAPIDEZ_SSR_QUEUE', 5),

    // Only render server side when the url has no other query parameters than these.
    'allowed_query_strings' => ['q', 'page'],

    // Marketing parameters that don't change the page, wildcards are supported.
    'ignored_query_strings' => [
        'utm_*',
        'gad_*',
        'gclid',
        'gbraid',
        'wbraid',
        'dclid',
        'srsltid',
        '_gl',
        'fbclid',
        'msclkid',
        'ttclid',
    ],

    // Seconds to reuse a render for urls with ignored query parameters.
    'cache_ttl' => env('RAPIDEZ_SSR_CACHE_TTL', 300),
];
