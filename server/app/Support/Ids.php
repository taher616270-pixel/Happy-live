<?php

namespace App\Support;

/**
 * The one place that decides what an id is (portal scope plan, step 0; replaces StrictId's and
 * BatchIds' two private copies of the same regex).
 *
 * An id is a plain positive integer: ^[1-9][0-9]*$, at most 18 digits (so it always fits PHP's
 * int and MySQL's BIGINT without wrapping). Everything else - "5abc", "05", "5.0", "34.9", " 5",
 * "+5", "5e0", "٥", arrays, floats, booleans, a 20-digit string - is NOT an id. The caller checks,
 * and stores, THE RETURNED INT, never the raw input: (int) "34.9" is 34 and passes a scope test
 * while MySQL stores the raw 34.9 as 35; "5,9" truncates to 5 in `where id = '5,9'` while
 * the vendor's Form::destroy() deletes 5 AND 9.
 */
final class Ids
{
    private const MAX_DIGITS = 18;

    /** The id if $raw is exactly a positive integer (int or canonical digit string), else null. */
    public static function one(mixed $raw): ?int
    {
        if (is_int($raw)) {
            return $raw > 0 ? $raw : null;
        }

        if (is_string($raw) && strlen($raw) <= self::MAX_DIGITS && preg_match('/\A[1-9][0-9]*\z/', $raw)) {
            return (int) $raw;
        }

        return null;
    }

    /** null, '', 0 and '0' mean "no value / no area" - a real value some rows carry, not malformed input. */
    public static function isNone(mixed $raw): bool
    {
        return $raw === null || $raw === '' || $raw === 0 || $raw === '0';
    }

    /**
     * A comma batch ("5,9", laravel-admin's bulk delete): split like the vendor does (explode on ',',
     * drop empty parts), every part through one() - anything else is a 404 - and de-duplicated.
     *
     * @return list<int>
     */
    public static function list(mixed $csv): array
    {
        // an array / object is never an id list: (string) on it is an ErrorException, a 500
        if (! is_scalar($csv) && $csv !== null) {
            abort(404, __('not found'));
        }

        $ids = [];

        foreach (explode(',', (string) $csv) as $part) {
            if ($part === '') {
                continue;
            }

            $id = self::one($part);

            if ($id === null) {
                abort(404, __('not found'));
            }

            if (!in_array($id, $ids, true)) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /** The canonical batch to hand the vendor: "7,7,9" -> "7,9". 404 when there is nothing in it. */
    public static function normalize(mixed $csv): string
    {
        $ids = self::list($csv);

        if ($ids === []) {
            abort(404, __('not found'));
        }

        return implode(',', $ids);
    }

    /**
     * Run $guard($singleId) for every id of the batch; the guard throws (abort / ModelNotFound) on the
     * first one that is out of scope, so nothing is written. 404 when the batch is empty.
     */
    public static function each(mixed $csv, callable $guard): void
    {
        foreach (self::list(self::normalize($csv)) as $id) {
            $guard($id);
        }
    }
}
