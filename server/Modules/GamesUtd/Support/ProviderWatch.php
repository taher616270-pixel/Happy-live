<?php

declare(strict_types=1);

namespace Modules\GamesUtd\Support;

use App\Helpers\Common;
use App\Models\Config;
use App\Services\Notifications\Notifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Modules\GamesUtd\Support\Studios\LeaderCcStudio;
use Modules\GamesUtd\Support\Studios\StudioAddresses;
use Modules\GamesUtd\Support\Studios\StudioNumbers;

/**
 * Tells the admins about a call of the first studio that needs a look: a signed call from an address that is not in
 * the saved list, and a make-up order with no bet behind it or above the alert limit.
 *
 * It only tells. It runs after the call is settled, and a failure here is logged and goes no further, so no win is
 * stopped or delayed and no answer changes.
 */
final class ProviderWatch
{
    /** The addresses the studio calls from, one per line. Empty = no check. */
    public const ADDRESSES_CONFIG = 'games_utd_studio_addresses';

    /** A make-up order above this number is told to the admins. Empty or 0 = no limit. */
    public const MAKE_UP_LIMIT_CONFIG = 'games_utd_make_up_alert_limit';

    /** One address is told once in this time. */
    private const ADDRESS_SECONDS = 3600;

    /** At most this many alerts of one kind in a window; the next one says there are more, and the rest are silent. */
    private const MOST_ALERTS = 20;

    private const WINDOW_SECONDS = 600;

    /** @return list<string> */
    public static function addresses(): array
    {
        return preg_split('/\s+/', (string) Common::getConfig(self::ADDRESSES_CONFIG), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    /**
     * An unchanged list is not checked again, so it never stops the rest of the card from being saved.
     *
     * @throws \InvalidArgumentException a message key the panel shows
     */
    public static function saveAddresses(string $raw, ?string $savedFrom): void
    {
        $sent = preg_split('/[\s,;]+/', $raw, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if ($sent === self::addresses()) {
            return;
        }
        Config::updateOrCreate(['name' => self::ADDRESSES_CONFIG], ['value' => implode("\n", StudioAddresses::clean($raw, $savedFrom))]);
    }

    /** A call whose signature was right and that is already answered. */
    public static function call(Request $request): void
    {
        self::quietly(function () use ($request): void {
            $ip = (string) $request->ip();
            $list = self::addresses();
            if ($list === [] || StudioAddresses::contains($list, $ip) || ! Cache::add('games_utd:other_address:' . hash('sha256', $ip), 1, self::ADDRESS_SECONDS)) {
                return;
            }
            $uid = (int) $request->input('uid');
            self::tell('other_address', ['ip' => $ip, 'user' => $uid], ['ip' => $ip, 'user_id' => $uid]);
        });
    }

    /** A make-up order that was just paid. `$matched` is null when its mark could not be written. */
    public static function makeUp(int $uid, string $orderId, mixed $gameId, mixed $roundId, int $coins, ?bool $matched): void
    {
        self::quietly(function () use ($uid, $orderId, $gameId, $roundId, $coins, $matched): void {
            $limit = max(0, (int) Common::getConfig(self::MAKE_UP_LIMIT_CONFIG));
            $over = $limit > 0 && $coins > $limit;
            $noBet = ! ($matched ?? WinMarker::hasBet($uid, $gameId, $roundId));
            if (! $noBet && ! $over) {
                return;
            }
            $reason = $noBet ? ($over ? 'make_up_no_bet_over_limit' : 'make_up_no_bet') : 'make_up_over_limit';
            self::tell('make_up', [
                'user' => $uid, 'coins' => number_format($coins), 'limit' => number_format($limit), 'order' => mb_substr($orderId, 0, 191),
            ], ['user_id' => $uid, 'coins' => $coins, 'order_id' => mb_substr($orderId, 0, 191)], $reason);
        });
    }

    /**
     * @param array<string,int|string> $words
     * @param array<string,int|string> $data
     */
    private static function tell(string $kind, array $words, array $data, ?string $reason = null): void
    {
        $window = 'games_utd:watch_alerts:' . $kind;
        Cache::add($window, 0, self::WINDOW_SECONDS);
        $count = (int) Cache::increment($window);
        if ($count > self::MOST_ALERTS + 1) {
            return;
        }
        $reason ??= $kind;
        if ($count === self::MOST_ALERTS + 1) {
            [$reason, $words, $data] = [$kind . '_many', [], []];
        }

        $studio = StudioNumbers::number(LeaderCcStudio::CODE) ?? 1;
        Notifier::sendSafely('games_utd.admin_studio_alert', 'admins', [
            'studio' => (string) $studio,
            'reason' => fn (string $language): string => __('games_utd::studio.alert_' . $reason, $words, $language),
        ], ['data' => ['studio' => $studio, 'reason' => $reason] + $data]);
    }

    private static function quietly(callable $watch): void
    {
        try {
            $watch();
        } catch (\Throwable $e) {
            Log::error('GamesUtd provider watch failed', \App\Support\FailureForLog::of($e));
        }
    }
}
