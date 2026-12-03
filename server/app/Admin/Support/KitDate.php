<?php

declare(strict_types=1);

namespace App\Admin\Support;

use Carbon\CarbonInterface;

/**
 * The one way the panel writes a moment ("30 October 2026 · 4:55 AM" / "30 أكتوبر 2026 · 4:55 ص"): day, month name, year, then the time with its
 * own AM/PM, in the language of the page. The text is wrapped in a span with dir="auto" so a right-to-left page does not shuffle its numbers and a
 * left-to-right one does not either.
 */
final class KitDate
{
    public static function text(?CarbonInterface $moment): string
    {
        return $moment === null ? '' : $moment->copy()->locale(app()->getLocale())->translatedFormat('j F Y · g:i A');
    }

    /** the moment as one unbreakable span (an empty moment is a dash) */
    public static function html(?CarbonInterface $moment): string
    {
        return $moment === null
            ? '<span class="pnl-dash">—</span>'
            : '<span class="pnl-when" dir="auto">' . e(self::text($moment)) . '</span>';
    }
}
