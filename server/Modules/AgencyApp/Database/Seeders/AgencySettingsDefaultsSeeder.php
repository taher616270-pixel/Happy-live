<?php

namespace Modules\AgencyApp\Database\Seeders;

use App\Helpers\Common;
use App\Models\Setting;
use Illuminate\Database\Seeder;

/**
 * The agencies' operating settings: the target earnings ratio and the week of the weekly target windows.
 *
 * The base does not seed them: a base installed alone has none of them, this feature plants them when it is installed
 * (slots.data.seeders) and on every db:seed while it is on. firstOrCreate: a value the owner set in the panel is never overwritten.
 */
class AgencySettingsDefaultsSeeder extends Seeder
{
    public const DEFAULTS = [
        // the target earnings ratio: all on diamonds (every client, 2026-09-27); RegularTarget refuses a ratio that does not sum to 100
        'diamonds' => '100',
        'hours' => '0',
        'days' => '0',
        'hours_days' => '2',
        // no week here: the week of the weekly target windows is Sunday to Saturday on every server and no setting moves it (TargetPeriod)
    ];

    public function run(): void
    {
        Common::withGuardedKeyWrite(function () {
            foreach (self::DEFAULTS as $key => $value) {
                Setting::firstOrCreate(['key' => $key], ['value' => $value]);
            }
        });
    }
}
