<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Services\Agencies;

use Illuminate\Support\Facades\DB;

/** whether a host agency is suspended (owner 11-13: the platform admin's frozen switch), read where its money is held or paid */
final class AgencySuspension
{
    public static function suspended(int $agencyId): bool
    {
        return (int) DB::table('agencies')->where('id', $agencyId)->value('is_frozen') === 1;
    }
}
