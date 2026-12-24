<?php

namespace Rapidez\Core\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use TorMorten\Eventy\Facades\Eventy;

class PreventCachingFailedSsr
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);

        if ($request->attributes->get('rapidez-ssr-failed')) {
            Eventy::filter('uncacheable.response', $response);
        }

        return $response;
    }
}
