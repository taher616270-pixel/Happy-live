<?php

namespace App\Http\Middleware;

use App\Support\ServerTiming;
use Closure;
use Illuminate\Http\Request;

/** First global middleware: starts the clock and, when SERVER_TIMING is on, answers with the Server-Timing header. */
class ServerTimingHeader
{
    public function handle(Request $request, Closure $next)
    {
        if (! ServerTiming::enabled()) {
            return $next($request);
        }

        ServerTiming::listen();
        ServerTiming::begin();

        $response = $next($request);
        $response->headers->set('Server-Timing', ServerTiming::header());

        return $response;
    }
}
