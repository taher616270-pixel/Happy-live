<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * #644: `stripe_test_secret_key` is the only Stripe key slot yet is named like a test key.
 * Copies its value to `stripe_secret_key` (the legacy row is NOT deleted: it stays as the
 * read fallback and is dropped by a later card once every client has been migrated).
 *
 * Idempotent and structural: does nothing unless the settings table and both columns it
 * needs exist, the legacy row holds a value, and the new row is missing or blank. A new row
 * that already has a value is never overwritten. The value is never read into a log line.
 */
return new class extends Migration
{
    private const LEGACY = 'stripe_test_secret_key';

    private const NEW = 'stripe_secret_key';

    public function up(): void
    {
        if (! Schema::hasTable('settings') || ! Schema::hasColumn('settings', 'key') || ! Schema::hasColumn('settings', 'value')) {
            return;
        }

        $legacy = DB::table('settings')->where('key', self::LEGACY)->first();

        if ($legacy === null || trim((string) $legacy->value) === '') {
            return;
        }

        $existing = DB::table('settings')->where('key', self::NEW)->first();

        if ($existing !== null && trim((string) $existing->value) !== '') {
            return;
        }

        if ($existing !== null) {
            DB::table('settings')->where('key', self::NEW)->update(['value' => $legacy->value]);
        } else {
            $row = (array) $legacy;
            unset($row['id']);
            $row['key'] = self::NEW;

            DB::table('settings')->insert($row);
        }

        Cache::forget(self::NEW);
        Cache::forget('settings.' . self::NEW);
        Cache::forget('all_settings');
    }

    public function down(): void
    {
        // Intentionally empty: the copied value is indistinguishable from an operator-saved one.
    }
};
