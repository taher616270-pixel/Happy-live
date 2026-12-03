<?php

namespace Modules\Live\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Modules\Live\Services\LiveStreamSettings;

/** The engine signs its webhook (sha256=<hmac of the raw body>) with the live broadcast's own callback secret. */
class VerifyLiveStreamWebhook
{
    public function handle(Request $request, Closure $next)
    {
        if (!LiveStreamSettings::get('callback_secret')) {
            Log::error('Live UTD-Stream webhook: the live engine is not configured (live.utd_stream.callback_secret is empty)');

            return response()->json(['message' => 'Live engine is not configured'], 503);
        }

        $signature = $request->header('X-UTD-Stream-Signature') ?? $request->header('X-UTD-Voice-Signature');

        if (!$signature) {
            Log::error('Live UTD-Stream webhook: Missing signature header');

            return response()->json(['message' => 'Missing signature'], 401);
        }

        $callbackSecret = LiveStreamSettings::get('callback_secret');

        if (!$callbackSecret) {
            Log::error('Live UTD-Stream webhook: Callback secret not configured');

            return response()->json(['message' => 'Webhook not configured'], 500);
        }

        $expected = 'sha256=' . hash_hmac('sha256', $request->getContent(), $callbackSecret);

        if (!hash_equals($expected, $signature)) {
            Log::error('Live UTD-Stream webhook: Invalid signature', ['ip' => $request->ip(), 'event' => $request->input('event')]);

            return response()->json(['message' => 'Invalid signature'], 401);
        }

        return $next($request);
    }
}
