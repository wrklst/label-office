<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Routing\Middleware\ThrottleRequests;

/**
 * The limit a route is given ("throttle:6,1") counts the requests to
 * that route. As the framework counts them, every limited route shares
 * one number per user or address, and the first of them to be asked
 * sets how long that number is kept: a visitor who opened a public page
 * a few times was turned away at another one, and an admin who invited
 * someone, which is limited by the hour, had every limited action
 * counted together for an hour. A route with two limits, one of its own
 * and one of its group, keeps a number for each. A limit that goes by a
 * name ("throttle:api") has its own key and is left as it is.
 */
class ThrottleRequestsPerRoute extends ThrottleRequests
{
    public function handle($request, Closure $next, $maxAttempts = 60, $decayMinutes = 1, $prefix = '')
    {
        if (func_num_args() === 3 && is_string($maxAttempts) && $this->limiter->limiter($maxAttempts) !== null) {
            return parent::handle($request, $next, $maxAttempts);
        }

        $route = $request->route();

        return parent::handle($request, $next, $maxAttempts, $decayMinutes, $prefix.sha1(($route?->getName() ?? $route?->uri())."|{$maxAttempts}|{$decayMinutes}"));
    }
}
