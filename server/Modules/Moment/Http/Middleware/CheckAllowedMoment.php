<?php

namespace  Modules\Moment\Http\Middleware;

use App\Helpers\Common;
use Closure;
use App\Services\SettingsService;
use Illuminate\Http\Request;

class CheckAllowedMoment
{

    public function handle(Request $request, Closure $next)
    {
        // Same cache slot
        // (moment_status is neither money- nor spoof-protected) and same
        // null-for-missing-row default as the old hand-rolled
        // Cache::rememberForever()+Setting::where() closure.
        $getSetting = fn ($key, $default = 0) => SettingsService::getSettingValue($key) ?? $default;

        $momentStatus = $getSetting('moment_status') ?? 0;
        if (!$momentStatus) {
            // Same refusal as every other closed feature (AppFeatureEnable,
            // FeatureRouteGuard), so it is never mistaken for an RBAC denial.
            $message = __('This feature has not been activated for you');

            if ($request->is('api/*') || $request->expectsJson()) {
                return Common::apiResponse(false, $message, null, 403);
            }

            abort(403, $message);
        }

        return $next($request);
    }
}
