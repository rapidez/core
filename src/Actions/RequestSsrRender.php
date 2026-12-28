<?php

namespace Rapidez\Core\Actions;

use Exception;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Rapidez\Core\Exceptions\SsrBusyException;
use Rapidez\Core\Exceptions\SsrUnavailableException;
use Rapidez\Core\Ssr\SsrClient;

class RequestSsrRender
{
    public function __construct(protected SsrClient $client) {}

    public function __invoke(array $payload, bool $remember = false): array
    {
        return $remember ? $this->remember($payload) : $this->request($payload);
    }

    protected function remember(array $payload): array
    {
        $compressed = Cache::remember(
            'ssr-render-' . md5(json_encode($payload)),
            config('rapidez.ssr.cache_ttl'),
            fn () => base64_encode(gzcompress(json_encode($this->request($payload)))),
        );

        return json_decode(gzuncompress(base64_decode($compressed)), true);
    }

    protected function request(array $payload): array
    {
        $start = microtime(true);

        try {
            $response = $this->client->request(config('rapidez.ssr.timeout'))->post('render', $payload);
        } catch (ConnectionException $e) {
            throw new SsrUnavailableException('SSR unavailable: ' . $e->getMessage(), previous: $e);
        }

        if ($response->status() === 503) {
            throw new SsrBusyException('SSR unavailable: too many renders are waiting');
        }

        if ($response->status() === 502) {
            throw new SsrUnavailableException('SSR unavailable: ' . $response->json('error'));
        }

        if (! $response->successful()) {
            throw new Exception('SSR failed: ' . $response->json('error', $response->body()));
        }

        return $response->json() + ['php_total' => round((microtime(true) - $start) * 1000)];
    }
}
