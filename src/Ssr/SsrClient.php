<?php

namespace Rapidez\Core\Ssr;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

class SsrClient
{
    public function request(int $timeout): PendingRequest
    {
        return Http::baseUrl(config('rapidez.ssr.url'))
            ->withToken($this->token())
            ->timeout($timeout);
    }

    public function isRunning(): bool
    {
        try {
            return $this->request(timeout: 2)->get('health')->successful();
        } catch (ConnectionException) {
            return false;
        }
    }

    public function token(): string
    {
        return hash_hmac('sha256', 'rapidez-ssr', config('app.key'));
    }
}
