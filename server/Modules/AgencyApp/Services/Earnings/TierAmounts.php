<?php

namespace Modules\AgencyApp\Services\Earnings;

use Illuminate\Database\Eloquent\Model;

/**
 * What a tier pays, as the owner wrote it (2026-11-11): an absolute dollar
 * amount for the host, one for the agency, one for the BD. Decimal strings
 * at scale 4, read straight from the row - nothing is derived from a
 * diamond rate or a percentage, and nothing is left for an "app share".
 *
 * THE ONE PRICING PATH. A tier without amounts (host_usd NULL: a row written
 * under the percentage model) prices NOTHING - there is no fallback to the
 * old columns, so an install that has not re-entered its ladder pays no
 * tier until it does, rather than paying a figure nobody typed.
 */
final class TierAmounts
{
    public const SCALE = 4;

    /** @return array{host: string, agency: string, bd: string}|null null for a tier without amounts */
    public static function of(Model $target): ?array
    {
        $host = $target->getAttribute('host_usd');

        if ($host === null || $host === '') {
            return null;
        }

        return [
            'host' => self::money($host),
            'agency' => self::money($target->getAttribute('agency_usd')),
            'bd' => self::money($target->getAttribute('bd_usd')),
        ];
    }

    public static function hasAmounts(Model $target): bool
    {
        return self::of($target) !== null;
    }

    private static function money($value): string
    {
        $value = trim((string) ($value ?? ''));

        return bcadd(is_numeric($value) ? $value : '0', '0', self::SCALE);
    }
}
