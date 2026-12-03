<?php

namespace Modules\AdvancedLogin\Database\Seeders;

use App\Helpers\Common;
use App\Models\Setting;
use Illuminate\Database\Seeder;

/**
 * The Google sign-in's setting (Third Party Settings): the OAuth client id (the sign-in audience), as an empty row.
 *
 * They were seeded by the base (database/seeders/OperatingSettingsDefaultsSeeder or WhiteLabelSettingsSeeder) until 2026-10-23: a base
 * installed alone has none of them, this feature plants them when it is installed (slots.data.seeders) and on every db:seed while it is
 * on. firstOrCreate: a value the owner set in the panel is never overwritten.
 */
class GoogleLoginSettingsDefaultsSeeder extends Seeder
{
    public const DEFAULTS = [
        'google_client_id' => '',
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
