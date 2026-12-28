<?php

namespace Rapidez\Core\Actions;

use Closure;
use Illuminate\Support\Facades\Cache;

class RememberSsrRender
{
    public function __invoke(array $payload, Closure $render): ?array
    {
        $compressed = Cache::remember(
            'ssr-render-' . md5(json_encode($payload)),
            config('rapidez.ssr.ignored_query_strings_cache'),
            fn () => $this->compress($render()),
        );

        return $this->decompress($compressed);
    }

    protected function compress(?array $ssr): ?string
    {
        return $ssr ? base64_encode(gzcompress(json_encode($ssr))) : null;
    }

    protected function decompress(?string $compressed): ?array
    {
        return $compressed ? json_decode(gzuncompress(base64_decode($compressed)), true) : null;
    }
}
