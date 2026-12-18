<?php

declare(strict_types=1);

namespace App\Support\Regions;

/**
 * The regions the platform never shows (Israel is not a country here, Palestine is). The ONE place of the server that names
 * their codes; every filter, guard and test reads them from here, never as literals (tests/Unit/Guards/NoIsraelAnywhereTest allows this file by name
 * and fails on any other). The same lists as the app's lib/src/core/base/excluded_regions.dart.
 *
 * A filter that uses these stays in the code even when no row of the region is left: it is what keeps an old row (a database that still has one)
 * out of every list.
 */
final class ExcludedRegions
{
    private const ISOS = ['IL'];

    private const ISO3S = ['ISR'];

    private const PHONE_CODES = ['972', '+972'];

    /** lower-case words a name of the region contains, in the languages people type it in */
    private const NAMES = ['israel', 'إسرائيل', 'اسرائيل'];

    /** @return list<string> ISO 3166-1 alpha-2 codes */
    public static function isos(): array
    {
        return self::ISOS;
    }

    /** @return list<string> ISO 3166-1 alpha-3 codes */
    public static function iso3s(): array
    {
        return self::ISO3S;
    }

    /** @return list<string> dial codes, with and without the plus */
    public static function phoneCodes(): array
    {
        return self::PHONE_CODES;
    }

    /** @return list<string> lower-case words a name of the region contains */
    public static function names(): array
    {
        return self::NAMES;
    }

    /** true when any of these describes an excluded region (the same test as the app's isExcludedRegion) */
    public static function isExcluded(?string $iso = null, ?string $name = null, ?string $phoneCode = null): bool
    {
        $code = strtoupper(trim((string) $iso));
        if ($code !== '' && (in_array($code, self::ISOS, true) || in_array($code, self::ISO3S, true))) {
            return true;
        }
        if (in_array(trim((string) $phoneCode), self::PHONE_CODES, true)) {
            return true;
        }
        $lower = mb_strtolower(trim((string) $name));
        foreach (self::NAMES as $word) {
            if ($lower !== '' && str_contains($lower, $word)) {
                return true;
            }
        }

        return false;
    }
}
