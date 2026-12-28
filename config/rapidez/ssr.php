<?php

return [
    // Render listings server side with the Node render server.
    // Build it with: node_modules/.bin/vite build --config vite.config.ssr.js
    // Run it with: php artisan rapidez:ssr
    'enabled' => env('RAPIDEZ_SSR', false),

    'url' => env('RAPIDEZ_SSR_URL', 'http://127.0.0.1:13714'),

    // Seconds to wait for the render server before rendering without SSR.
    'timeout' => env('RAPIDEZ_SSR_TIMEOUT', 2),

    // Every render gets a new process, this many are kept ready and can render at the same time.
    'processes' => env('RAPIDEZ_SSR_PROCESSES', 2),

    // Maximum heap size in MB of one render process.
    'memory' => env('RAPIDEZ_SSR_MEMORY', 512),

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

    // Requests a template can do while rendering besides searching, everything else is refused.
    // For example: 'POST /api/prices' or 'GET https://example.com/stock'
    'allowed_requests' => [],

    // Maximum number of requests one render can do, searches included.
    'max_requests' => env('RAPIDEZ_SSR_MAX_REQUESTS', 10),

    // Seconds to reuse a render for urls with ignored query parameters.
    'cache_ttl' => env('RAPIDEZ_SSR_CACHE_TTL', 300),
];
