<?php

declare(strict_types=1);

namespace Modules\Mall\Tests\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The host level add-on closes its API and its panel pages with its own switch (app_features.host_level), and a freshly migrated
 * test database holds that row CLOSED (it is the owner's step to open it, like every add-on). A test that opens a host level page
 * opens the switch first, inside its own transaction.
 */
final class HostLevelSwitch
{
    public static function open(): void
    {
        DB::table('app_features')->updateOrInsert(
            ['slug' => 'host_level'],
            ['name' => 'Host Level Feature', 'name_ar' => 'x', 'status' => 1, 'created_at' => now(), 'updated_at' => now()],
        );
        Cache::forget('app_feature_status_host_level');
    }
}
