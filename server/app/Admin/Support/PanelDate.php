<?php

declare(strict_types=1);

namespace App\Admin\Support;

use Carbon\Carbon;

/**
 * How a date shows in the panel: "26 Oct 2026, 04:01" in the panel's language and the app's time zone, as a <time> element that keeps the exact
 * moment in its datetime attribute (and in its title). laravel-admin's grids print a date column as the model serialised it
 * ("2026-10-24T02:01:55.000000Z"); resources/views/vendor/admin/grid/table.blade.php passes every cell through cell(), so every table shows the same
 * date without each screen formatting its own. Only a cell that is nothing but a date is touched.
 */
final class PanelDate
{
    private const ISO = '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:?\d{2})$/';

    private const SQL = '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/';

    public static function cell(string $html): string
    {
        $plain = trim($html);
        if ($plain === '' || (preg_match(self::ISO, $plain) !== 1 && preg_match(self::SQL, $plain) !== 1)) {
            return $html;
        }

        return self::time($plain);
    }

    public static function time(string $value): string
    {
        try {
            $moment = Carbon::parse($value)->setTimezone((string) config('app.timezone'));
        } catch (\Throwable) {
            return e($value);
        }
        $moment->locale(app()->getLocale());

        return sprintf(
            '<time class="pnl-date" datetime="%s" title="%s">%s</time>',
            e($moment->toIso8601String()),
            e($moment->isoFormat('LLLL')),
            e($moment->isoFormat('D MMM YYYY, HH:mm'))
        );
    }
}
