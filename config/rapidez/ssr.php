<?php

return [
    // POC: render listings server side with the Node render server.
    // Build it with: node_modules/.bin/vite build --config vite.config.ssr.js
    // Run it with: php artisan rapidez:ssr
    'enabled' => env('RAPIDEZ_SSR', false),

    'url' => env('RAPIDEZ_SSR_URL', 'http://127.0.0.1:13714'),

    // Seconds to wait for the render server before rendering without SSR.
    'timeout' => env('RAPIDEZ_SSR_TIMEOUT', 2),

    'memory' => env('RAPIDEZ_SSR_MEMORY', 1024),

    'queue' => env('RAPIDEZ_SSR_QUEUE', 5),

    'allowed_query_strings' => ['q', 'page'],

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

    'ignored_query_strings_cache' => env('RAPIDEZ_SSR_IGNORED_QUERY_STRINGS_CACHE', 300),
];
