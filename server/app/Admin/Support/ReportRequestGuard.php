<?php

namespace App\Admin\Support;

/**
 * What a read-only report page refuses before it builds a grid.
 *
 * The vendor grid reads its reserved parameters (`_export_`, `_columns_`, `__search__`, ...) with explode() and
 * similar calls, so an array there is a 500; and `disableExport()` only hides the export button - `?_export_=all`
 * still streams every row the grid filters to. A report that offers no export refuses the request:
 *  - `_export_` in any form: 403, unless the page passes `allowExport: true` (a report that offers an export): then `_export_` as one value passes
 *    and as an array is still 422;
 *  - any underscore-prefixed (reserved) parameter sent as an array: 422, except `_sort` which the grid itself
 *    reads as an array;
 *  - the page's own filters and paging, when given, as arrays: 422.
 */
final class ReportRequestGuard
{
    /**
     * @param list<string> $singleValued the page's own parameters, each one value
     * @param bool $allowExport true on a report that offers an export; the default refuses it
     */
    public static function refuse(array $singleValued = [], bool $allowExport = false): void
    {
        $request = request();

        if (! $allowExport && $request->has('_export_')) {
            abort(403);
        }

        foreach ($request->input() as $name => $value) {
            if (is_array($value) && str_starts_with((string) $name, '_') && $name !== '_sort') {
                abort(422);
            }
        }

        foreach ($singleValued as $name) {
            if (is_array($request->input($name))) {
                abort(422);
            }
        }
    }
}
