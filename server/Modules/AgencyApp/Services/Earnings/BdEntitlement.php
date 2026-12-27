<?php

namespace Modules\AgencyApp\Services\Earnings;

use App\Support\FeatureCalls;
use Illuminate\Support\Facades\DB;

/**
 * Whether a BD amount on a tier or a unit is owed at all: only when the BD
 * add-on is installed (it answers bd.installed; without it nobody does) AND
 * the agency the host earns in has a BD. Otherwise the BD's amount is 0 -
 * it goes to nobody else (owner, 2026-11-11: the BD field is not even shown
 * without the add-on).
 */
final class BdEntitlement
{
    public static function addonInstalled(): bool
    {
        return (bool) FeatureCalls::call('bd.installed', false);
    }

    public static function forAgency(int $agencyId): bool
    {
        if ($agencyId <= 0 || ! self::addonInstalled()) {
            return false;
        }

        return (int) (DB::table('agencies')->where('id', $agencyId)->value('bd_id') ?? 0) > 0;
    }
}
