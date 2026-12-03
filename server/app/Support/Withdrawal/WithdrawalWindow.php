<?php

namespace App\Support\Withdrawal;

/**
 * The withdrawal day window (the days of the month money may be taken out). The base's, so the withdrawal engine and every feature that takes money out
 * ask the same days without naming the wallet: the wallet's class of the same name extends it, same code as it
 * always had (it was moved verbatim, 2026-11-14).
 */
class WithdrawalWindow
{
    /**
     * Whether today's day-of-month falls inside an inclusive [from, to] window.
     * A full 1..31 window is therefore always open. Values are clamped to 1..31;
     * a reversed window (from > to, i.e. a mis-saved config) is treated as OPEN
     * so a bad admin entry never silently locks every user out.
     */
    public static function isWithinDayWindow(int $from, int $to): bool
    {
        $from = max(1, min(31, $from));
        $to   = max(1, min(31, $to));
        $today = (int) date('j');
        // نافذة عادية: from <= to. أما النافذة العابرة للشهر (from > to، مثل 25→5)
        // فمقصودة: من from لآخر الشهر أو من 1 لـ to — بدل fail-open الصامت الذي كان
        // يفتح النافذة دائمًا على أي إدخال معكوس.
        if ($from <= $to) {
            return $today >= $from && $today <= $to;
        }
        return $today >= $from || $today <= $to;
    }

    /**
     * A day-of-month setting, clamped to 1..31, falling back to $default when
     * the setting is unset/blank/non-numeric so an unconfigured window is full.
     */
    public static function dayWindowValue(string $key, int $default): int
    {
        $value = \App\Services\SettingsService::getSettingValue($key);
        if ($value === null || $value === '' || !is_numeric($value)) {
            return $default;
        }
        return max(1, min(31, (int) $value));
    }

    /**
     * The wallet withdrawal day window: ['open' => bool, 'from' => int, 'to' => int].
     * Unset settings default to a full 1..31 window (always open).
     */
    public static function withdrawWindow(): array
    {
        $from = self::dayWindowValue('withdraw_from_day', 1);
        $to   = self::dayWindowValue('withdraw_to_day', 31);
        return ['open' => self::isWithinDayWindow($from, $to), 'from' => $from, 'to' => $to];
    }

    /** Whether wallet withdrawals are within their allowed day window. */
    public static function withdrawWindowOpen(): bool
    {
        return self::withdrawWindow()['open'];
    }
}
