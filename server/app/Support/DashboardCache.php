<?php

namespace App\Support;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;

/**
 * the dashboards (owner, scoped portals) answered
 * every AJAX request with a fresh run of its queries, and opened with up to 22 of
 * them. This is the one place that decides what a cached answer is keyed by, so a
 * number can never be served to someone it was not computed for:
 *
 *  - the PORTAL (the admin's and each scoped portal's own controller and scope);
 *  - the SCOPE of the signed-in account (the areas it may see - a scoped account
 *    its own, the owner everything);
 *  - the ENDPOINT and its own parameters (period, from, to, days);
 *  - the LOCALE (labels and month names are translated server-side);
 *  - TODAY's date (an endpoint whose default range is "today" must not answer with
 *    yesterday's range for the first minute after midnight).
 *
 * What is stored is the encoded body of a 200 answer, so a hit is byte-for-byte what
 * the live query returned. An error answer is never stored.
 */
final class DashboardCache
{
    /** Query-string keys that are not parameters of the answer (jQuery's cache-buster, ...). */
    private const IGNORED_PARAMS = ['_'];

    public static function key(string $portal, string $endpoint, string $scope, array $params): string
    {
        foreach (self::IGNORED_PARAMS as $ignored) {
            unset($params[$ignored]);
        }
        ksort($params);

        return 'dash:v1:' . $portal . ':' . $endpoint
            . ':' . md5($scope)
            . ':' . md5(json_encode($params))
            . ':' . app()->getLocale()
            . ':' . \App\Support\Boundaries::today();
    }

    /**
     * @param  Closure(): JsonResponse  $compute
     */
    public static function remember(string $key, int $ttl, Closure $compute): JsonResponse
    {
        $hit = Cache::get($key);

        if (is_string($hit)) {
            return JsonResponse::fromJsonString($hit);
        }

        $response = $compute();

        if ($response instanceof JsonResponse && $response->getStatusCode() === 200) {
            Cache::put($key, $response->getContent(), $ttl);
        }

        return $response;
    }
}
