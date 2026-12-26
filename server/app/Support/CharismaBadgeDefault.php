<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The charisma badge switch's declared default, planted when missing.
 *
 * VoiceRooms declares `charisma_badge` = '1' as a setting default, but the
 * installer only plants declared defaults while feature:install runs, and
 * on this host the install script never reaches the container. The row
 * therefore never existed, the badge middleware read it as off, and
 * charisma-levels answered 403 with the feature itself enabled: no
 * charisma badge could ever load in a room.
 *
 * Insert-if-missing only: a value the owner set in the panel (including
 * off) is never touched. Runs in the base, no signed module is edited.
 */
final class CharismaBadgeDefault
{
    public static function plant(): void
    {
        try {
            if (! is_dir(base_path('Modules/VoiceRooms')) || ! Schema::hasTable('settings')) {
                return;
            }
            if (DB::table('settings')->where('key', 'charisma_badge')->exists()) {
                return;
            }
            DB::table('settings')->insert([
                'key' => 'charisma_badge',
                'value' => '1',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            \App\Services\SettingsService::forgetSettingCaches('charisma_badge');
        } catch (\Throwable) {
            // a settings table that is not ready yet must not break boot;
            // the next request plants it once the table answers
        }
    }
}
