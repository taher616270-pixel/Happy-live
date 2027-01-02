<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The kill switch of the invitation (setting stop_invite_code) is the invitation feature's own now: its button lives on the
 * invitation settings page, no longer on the base's user-settings screen. Common::stopSwitch() reads a key that is in neither
 * store as ENGAGED (fail-closed), and nothing seeded this one on a server that never had it, so a fresh install of the feature
 * would open with every invitation stopped and the owner unable to tell why.
 *
 * ONLY on a fresh install of the feature (its tables are created in this same batch). A server that already had the invitation keeps
 * what it has, even when the key is absent: there the absence has been stopping every invitation, and seeding '0' would reopen paid
 * invitations silently; the owner opens it with the switch.
 *
 * Insert-if-missing, '0' (invitations on): a row that exists, '1' or '0', is never touched. DB::table() on purpose: the Setting
 * model's money-key guard is an Eloquent event, which a direct insert never fires; the one thing the model write also did that
 * matters is forgetting the cache slots the read path uses, inlined below so the seed takes effect at once.
 */
return new class extends Migration {
    private const KEY = 'stop_invite_code';
    private const FIRST = '2023_12_11_142645_create_user_code_invitations_table';

    public function up(): void
    {
        if (! Schema::hasTable('settings')) {
            return;
        }

        $createdIn = DB::table('migrations')->where('migration', self::FIRST)->value('batch');
        if ((int) $createdIn < (int) DB::table('migrations')->max('batch')) {
            return;
        }

        if (DB::table('settings')->where('key', self::KEY)->exists()) {
            return;
        }

        DB::table('settings')->insert([
            'key' => self::KEY,
            'value' => '0',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Cache::forget(self::KEY);
        Cache::forget('settings.' . self::KEY);
    }

    public function down(): void
    {
        // nothing to undo: removing the row would stop every invitation again (fail-closed)
    }
};
