<?php

namespace Modules\Gifts\Support;

use App\Helpers\Common;

/**
 * The two gift-combo durations the app owner sets from the panel, and the one
 * place that decides what they mean, what they may be, and what the app gets
 * when they were never set.
 *
 * They look alike and are not — naming them both "combo window" once already
 * flattened the difference and cut the lucky panel from three seconds to one:
 *
 *  - NORMAL is a SEND DELAY. Nothing leaves while it runs; every tap restarts
 *    it and adds to the batch, and the whole batch ships when it expires. The
 *    number is literally how long the sender waits to see their gift, which is
 *    why ZERO is a legitimate setting: no combo, the gift leaves on the tap.
 *
 *  - LUCKY is a SESSION LENGTH. Sending does NOT wait for it — taps are shipped
 *    continuously while the user is still tapping. It only decides how long the
 *    lucky panel stays open after the LAST tap, i.e. how long they may keep
 *    going. Zero there does not make anything faster: it closes the panel the
 *    instant a tap lands and the gift box comes back in the user's face, so the
 *    floor is one second.
 *
 * The interval that batches accumulated lucky taps into one request per second
 * is deliberately NOT here and is not settable from anywhere: it is the
 * server's protection against one request per tap, not a preference.
 */
final class GiftComboSettings
{
    public const NORMAL_KEY = 'gift_combo_normal_delay_seconds';
    public const LUCKY_KEY  = 'gift_combo_lucky_session_seconds';

    /**
     * What the app does today. A fresh install therefore behaves exactly as it
     * does now with nobody touching the panel and no seeded row.
     */
    public const NORMAL_DEFAULT_SECONDS = 1;
    public const LUCKY_DEFAULT_SECONDS  = 3;

    public const NORMAL_MIN_SECONDS = 0;
    public const LUCKY_MIN_SECONDS  = 1;

    /** Past ten seconds the sender is just staring at a ring that will not drain. */
    public const MAX_SECONDS = 10;

    /**
     * Delivered on app-check (cached by the client for gift boxes outside a
     * place — moment, reel, chat) and again on every place entry, so the gift
     * sheet already holds the value when it opens.
     *
     * Milliseconds and integers: the client builds a Duration from it directly,
     * with no decimal parsing and no locale-dependent float.
     *
     * @return array{normal_delay_ms: int, lucky_session_ms: int}
     */
    public static function payload(): array
    {
        return [
            'normal_delay_ms'  => self::normalDelaySeconds() * 1000,
            'lucky_session_ms' => self::luckySessionSeconds() * 1000,
        ];
    }

    public static function normalDelaySeconds(): int
    {
        return self::read(self::NORMAL_KEY, self::NORMAL_DEFAULT_SECONDS, self::NORMAL_MIN_SECONDS);
    }

    public static function luckySessionSeconds(): int
    {
        return self::read(self::LUCKY_KEY, self::LUCKY_DEFAULT_SECONDS, self::LUCKY_MIN_SECONDS);
    }

    /**
     * The admin-facing reason a submitted value was refused, or null when the
     * submission is fine. Keys that were not submitted are not touched.
     */
    public static function rejectionMessage(array $data): ?string
    {
        $bounds = [
            self::NORMAL_KEY => [self::NORMAL_MIN_SECONDS, 'gifts::admin.gift_combo_normal_invalid'],
            self::LUCKY_KEY  => [self::LUCKY_MIN_SECONDS,  'gifts::admin.gift_combo_lucky_invalid'],
        ];

        foreach ($bounds as $key => [$min, $message]) {
            if (!array_key_exists($key, $data)) {
                continue;
            }

            $seconds = filter_var(trim((string) $data[$key]), FILTER_VALIDATE_INT);

            if ($seconds === false || $seconds < $min || $seconds > self::MAX_SECONDS) {
                return __($message, ['min' => $min, 'max' => self::MAX_SECONDS]);
            }
        }

        return null;
    }

    /**
     * Clamped on read as well as on save. The settings table has generic
     * writers that take the key from the request (SettingController::
     * the mode update), so a value outside the panel's range can reach the row
     * without ever passing the form — and a stray row here would ship a broken
     * duration to the whole fleet on the next place entry.
     */
    private static function read(string $key, int $default, int $min): int
    {
        $value = Common::getSettingValue($key);

        if ($value === null || !is_numeric($value)) {
            return $default;
        }

        return max($min, min(self::MAX_SECONDS, (int) $value));
    }
}
