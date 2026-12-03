<?php

namespace App\Http\Middleware;

use App\Domain\Services\DeviceHistoryService;
use App\Helpers\Common;
use App\Support\DeviceIds;
use App\Support\DeviceSessionTokens;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class CheckLatestToken
{
    private const TTL_SECONDS = 86400;

    /** the most device rows one account keeps from this request path */
    private const MAX_DEVICE_ROWS = 30;

    /**
     * Enforce single-device login without a per-request DB query.
     *
     * PERFORMANCE FIX: the previous implementation ran an extra query on
     * personal_access_tokens for every authenticated request to fetch the
     * latest token. Sanctum already resolves the token used to authenticate as
     * $user->currentAccessToken() (in memory, zero queries). The single-device
     * rule is simply: the token used to authenticate must be the newest one.
     * We compare currentAccessToken()->id against a cached latest_token_id,
     * kept in sync by PersonalAccessTokenObserver (createToken / delete). On a
     * cache miss we read the current max once (DB = source of truth) and cache
     * it — not a fallback that hides failure, but a self-healing cache.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // One device per account, for good: there is no setting to loosen it.
        if (Auth::check()) {
            $user = Auth::user();
            $currentToken = $user->currentAccessToken();

            // No resolvable token on the authenticated user => not authenticated.
            if (!$currentToken || $currentToken->getKey() === null) {
                return \App\Services\Http\ApiResponseService::error('common.unauthenticated', [], 401, []);
            }

            // A service token is not a device session, so there is nothing here
            // to compare it against: it was minted while the person was already
            // signed in, and the app token it was minted alongside is still the
            // session. Judging it by this rule is what turned opening an embedded webview
            // into "Another device login with your account" on the same phone.
            if (!DeviceSessionTokens::isSession($currentToken)) {
                return $next($request);
            }

            $latestTokenId = $this->latestTokenId($user);

            if ($latestTokenId === null) {
                return \App\Services\Http\ApiResponseService::error('common.unauthenticated', [], 401, []);
            }

            if ((int) $currentToken->getKey() !== (int) $latestTokenId) {
                // the app tells the person which device took the session over (the newest row of the account's device history)
                $deviceName = \App\Models\UserDevicesHistory::query()->where('user_id', $user->getKey())->whereNotNull('device_name')->latest('id')->value('device_name');

                // the dialog the app shows (session_replaced): the title and the text in the request's language, the device named
                return Common::apiResponse(0, __('Another device login with your account'), [
                    'device_name' => $deviceName,
                    'notice' => \App\Services\Notifications\Notifier::renderSafely('session_replaced', app()->getLocale(), ['device' => (string) ($deviceName ?: __('another device'))]),
                ], 505);
            }

            $this->noteDeviceInfo($request, (int) $user->getKey(), $user->device_token);
        }

        return $next($request);
    }

    /**
     * A device that was already signed in when the app began naming its model and system is recorded here, not only at login.
     * Once a day per device and set of values (cache add), so a request costs a cache read and the table is written when the values change.
     */
    private function noteDeviceInfo(Request $request, int $userId, ?string $currentDevice): void
    {
        $model = DeviceIds::modelFromRequest($request);
        $os = DeviceIds::osVersionFromRequest($request);
        $device = DeviceIds::fromRequest($request);
        if ($device === null || ($model === null && $os === null)) {
            return;
        }

        if (Cache::add('device_info_seen_' . $userId . '_' . md5($device . '|' . $model . '|' . $os), 1, self::TTL_SECONDS)) {
            // the header is the client's to choose: a device that is not the account's own device and not already on its list is NOT added
            // here (login adds a device), and an account never holds more than MAX_DEVICE_ROWS of them
            $known = \App\Models\UserDevicesHistory::query()->where('user_id', $userId)->where('device_token', $device)->exists();
            if (! $known && ($currentDevice !== $device
                || \App\Models\UserDevicesHistory::query()->where('user_id', $userId)->count() >= self::MAX_DEVICE_ROWS)) {
                return;
            }
            (new DeviceHistoryService())->saveDeviceUser($userId, $device, $model, $os);
        }
    }

    /**
     * The id of the user's newest DEVICE SESSION token, read from cache and
     * rebuilt from the DB (single point lookup) only on a cache miss.
     *
     * The max() has to carry the same condition the observer writes the cache
     * under, or the two halves disagree the moment a key expires: the cache
     * would name the app's token while this returned the service token's, and every
     * request after the TTL would 505.
     */
    private function latestTokenId($user): ?int
    {
        $cacheKey = 'latest_token_id_' . $user->id;

        $cached = Cache::get($cacheKey);
        if ($cached !== null) {
            return (int) $cached;
        }

        $latestId = DeviceSessionTokens::only($user->tokens())->max('id');
        if ($latestId === null) {
            return null;
        }

        Cache::put($cacheKey, (int) $latestId, self::TTL_SECONDS);

        return (int) $latestId;
    }
}
