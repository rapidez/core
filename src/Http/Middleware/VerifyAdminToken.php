<?php

namespace Rapidez\Core\Http\Middleware;

use Closure;
use Illuminate\Support\Str;

class VerifyAdminToken
{
    public function handle($request, Closure $next)
    {
        $token = config('rapidez.admin_token');

        if (Str::startsWith($token, 'base64:')) {
            $token = base64_decode(substr($token, 7));
        }

        $requestToken = $request->bearerToken() ?: $request->token;

        abort_if($requestToken !== $token, 401);

        return $next($request);
    }
}
