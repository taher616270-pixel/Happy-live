<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Before gifts 1.2.141 a price edited in the panel did not move `gifts_update_at`, the stamp the phones compare to drop their copy of the
 * catalogue (only the on/off switch and the animation moved it). A phone that holds a copy made before such an edit shows the old price
 * (EEE: 33 in the panel, 0 on the phone) until something else moves the stamp. This moves it once, at the install of the version that fixes
 * the observer, so every phone drops its copy and reads the catalogue as it is now. The server's own per-gift copy of the send path
 * (`gift_<id>`, an hour) is dropped too.
 *
 * Only a stamp and caches: nothing of a gift, a price or a coin is read or changed. Safe to run any number of times (each run only moves the
 * stamp to the present). down() has nothing to put back.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('gifts')) {
            return;
        }

        foreach (DB::table('gifts')->pluck('id') as $id) {
            Cache::forget("gift_{$id}");
        }
        try {
            \App\Support\TaggedCache::flush(['gifts']);
        } catch (\Throwable) {
            // a cache that cannot be flushed is rebuilt by its own expiry; the stamp below is what reaches the phones
        }

        settings()->set('gifts_update_at', time());
    }

    public function down(): void
    {
    }
};
