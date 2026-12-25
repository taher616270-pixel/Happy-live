<?php

namespace Modules\VoiceRooms\Charisma\Http;

use Closure;
use App\Services\SettingsService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CharismaBadgeMiddleware
{
    /**
     * Handle an incoming request.
     * Blocks the request if the 'charisma_badge' setting is disabled.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Reads settings through
        // SettingsService instead of a hand-rolled Cache::rememberForever() +
        // Setting::where() - same cache slot (settingCacheKey('charisma_badge')
        // is the bare key, unaffected), same null-for-missing-row default.
        $charismaBadge = SettingsService::getSettingValue('charisma_badge') ?? 0;

        if (!$charismaBadge) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'status' => 0,
                    'message' => 'Charisma badge feature is currently disabled.',
                    'data' => [],
                ], 403);
            }

            abort(404);
        }

        return $next($request);
    }
}
