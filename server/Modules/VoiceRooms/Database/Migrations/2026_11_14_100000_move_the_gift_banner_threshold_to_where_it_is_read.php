<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * The rooms' settings screen saved the gift banner threshold (total_gift_price) in `configs`, and GiftLogService reads it from `settings`: what the admin
 * typed changed nothing, so the number that was really in force is `settings` (or the reader's default, 2000, when there is no row). The screen writes
 * `settings` now. The old configs row is NOT moved (moving it would change the behaviour of every server that has one: a 0 there would put the banner on
 * every gift); it is logged and deleted. Run again: nothing left to delete.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('configs') || ! Schema::hasTable('settings')) {
            return;
        }

        $config = DB::table('configs')->where('name', 'total_gift_price')->value('value');
        if ($config === null) {
            return;
        }

        Log::warning('deleting the gift banner threshold left in configs (it was never read; the value in force is settings or the default)', [
            'configs' => trim((string) $config),
            'settings' => DB::table('settings')->where('key', 'total_gift_price')->value('value'),
        ]);

        DB::table('configs')->where('name', 'total_gift_price')->delete();

        Cache::forget('all_settings');
        Cache::forget('all_configs');
    }

    public function down(): void
    {
        // nothing: the value lives in settings, where it is read
    }
};
