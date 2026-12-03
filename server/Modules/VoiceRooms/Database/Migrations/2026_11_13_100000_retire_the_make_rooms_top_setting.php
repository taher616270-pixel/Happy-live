<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * "All rooms on / all rooms top" (settings.make_rooms_top) is retired (owner, 2026-11-13): an open room is listed in the app's
 * Most Popular even when nobody is in it (a live stream still disappears when it is empty), so there is no choice left to make.
 * The value is logged before the row goes. down() puts the row back with the value it had, nothing reads it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('settings')) {
            return;
        }

        $rows = DB::table('settings')->where('key', 'make_rooms_top')->get(['key', 'value']);
        if ($rows->isNotEmpty()) {
            Log::warning('retiring the make_rooms_top setting', ['rows' => $rows->pluck('value', 'key')->all()]);
            DB::table('settings')->where('key', 'make_rooms_top')->delete();
        }

        Cache::forget('all_settings');
        Cache::forget('make_rooms_top');
        Cache::forget('rooms_make_rooms_top');
    }

    public function down(): void
    {
        // nothing: the row held a switch no code reads any more
    }
};
