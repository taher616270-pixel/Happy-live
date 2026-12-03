<?php

namespace Modules\Chat\Http\Middleware;

use App\Support\ExternalServices;
use Closure;
use Illuminate\Http\Request;

class EnsureChatRealtime
{
    public function handle(Request $request, Closure $next)
    {
        if (! ExternalServices::available('pusher')) {
            return response()->json([
                'status' => false,
                'code' => 'chat_needs_pusher',
                'message' => __('Chat is unavailable right now: it needs Pusher, which is not set up on this server.'),
            ], 503);
        }

        return $next($request);
    }
}
