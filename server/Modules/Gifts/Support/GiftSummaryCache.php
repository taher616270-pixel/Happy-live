<?php

namespace Modules\Gifts\Support;

use Carbon\Carbon;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * meow-live-backend#442 (owner's decision): /admin/gift-summary adds up every gift
 * ever sent - two aggregates over the whole gift_logs table, ~200ms each at 512k rows however
 * well they are written. The page is therefore served from a 5-minute cache, and says so on
 * screen with the time of the last refresh.
 *
 * What is cached is the DATA the grid shows (its total and its rows, and the visitors per
 * place), never the page: the page carries the viewer's menu, permissions and tokens. The key
 * is the query itself - its SQL and every binding - so the tab, the date range, the ranking
 * type, the sort, the page and the page size are all in it, and two different filters can
 * never read each other's numbers.
 */
final class GiftSummaryCache
{
    public const TTL_SECONDS = 300;

    private const IGNORED_PARAMS = ['_', '_pjax', '_token'];

    public static function key(string $part, string $sql, array $bindings, array $extra = []): string
    {
        return 'giftsummary:v1:' . $part . ':' . app()->getLocale()
            . ':' . sha1(json_encode([$sql, $bindings, $extra], JSON_PARTIAL_OUTPUT_ON_ERROR));
    }

    /**
     * @param  Closure(): mixed  $compute
     */
    public static function remember(string $key, Closure $compute, bool $stampsPage = false): mixed
    {
        // A cache that is down must cost the page its speed, never its answer: it counts again.
        $hit = self::safely(fn () => Cache::get($key));

        if (is_array($hit) && array_key_exists('value', $hit)) {
            return $hit['value'];
        }

        $value = $compute();

        self::safely(function () use ($key, $value, $stampsPage) {
            Cache::put($key, ['value' => $value], self::TTL_SECONDS);

            if ($stampsPage) {
                Cache::put(self::stampKey(), now()->getTimestamp(), self::TTL_SECONDS);
            }
        });

        return $value;
    }

    /** The time the numbers on THIS page (its filters, its page) were last computed; now, if they are being computed now. */
    public static function refreshedAt(): Carbon
    {
        $at = self::safely(fn () => Cache::get(self::stampKey()));

        return Carbon::createFromTimestamp(is_int($at) ? $at : now()->getTimestamp(), config('app.timezone'));
    }

    private static function safely(Closure $cache): mixed
    {
        try {
            return $cache();
        } catch (\Throwable $e) {
            Log::warning('gift summary cache unavailable', ['error' => $e->getMessage()]);

            return null;
        }
    }

    /** What the page is, as far as the numbers go: every query parameter, order-independent. */
    private static function stampKey(): string
    {
        $params = request()->query();
        foreach (self::IGNORED_PARAMS as $ignored) {
            unset($params[$ignored]);
        }
        ksort($params);

        return 'giftsummary:v1:stamp:' . app()->getLocale() . ':' . sha1(json_encode($params));
    }
}
