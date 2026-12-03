<?php

namespace Modules\Events\Support;

/**
 * The one way an event page writes a figure (the same rule as the app's `AppNum.adaptive`): a small number in full with its thousands
 * separators, from 100,000 up short (125K, 1.3M, 1B). The pages of the charge king, the weekly star and the weekly CP all use it.
 */
final class EventNumber
{
    public const SHORT_FROM = 100000;

    public static function adaptive(int|float|string|null $value): string
    {
        $number = (float) $value;

        return abs($number) < self::SHORT_FROM ? number_format($number, 0, '.', ',') : numToString($number);
    }
}
