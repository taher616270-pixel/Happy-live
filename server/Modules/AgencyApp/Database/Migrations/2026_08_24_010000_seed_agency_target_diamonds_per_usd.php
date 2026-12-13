<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Moves the agency-target conversion rate onto its own, owner-editable key.
 *
 * The rate used to live in `zones_coins`, set from Charge Settings and derived
 * from the zone-manager rate. That concept was removed and SettingsController
 * then stopped persisting `zones_coins` at all, so the payout math (host share,
 * agency share, app profit, country-manager share) kept dividing by a row no
 * page in the panel could edit any more.
 *
 * This copies the existing value across UNCHANGED, so every target keeps its
 * current price to the cent. Nothing is recalculated and no target row is
 * touched — only the settings key the rate is read from.
 */
return new class extends Migration
{
    private const NEW_KEY = 'agency_target_diamonds_per_usd';
    private const LEGACY_KEY = 'zones_coins';

    public function up(): void
    {
        if (!Schema::hasTable('settings')) {
            return;
        }

        // Never overwrite a rate the owner has already set from the panel.
        $existing = DB::table('settings')->where('key', self::NEW_KEY)->value('value');
        if (is_numeric($existing) && (float) $existing > 0) {
            return;
        }

        $legacy = DB::table('settings')->where('key', self::LEGACY_KEY)->value('value');
        if (!is_numeric($legacy) || (float) $legacy <= 0) {
            // No usable legacy value: leave the key absent so the resolver's own
            // fallback stays in charge rather than seeding a wrong price here.
            return;
        }

        DB::table('settings')->updateOrInsert(
            ['key' => self::NEW_KEY],
            ['value' => (string) (float) $legacy]
        );

        Cache::forget(self::NEW_KEY);
    }

    public function down(): void
    {
        if (!Schema::hasTable('settings')) {
            return;
        }

        DB::table('settings')->where('key', self::NEW_KEY)->delete();
        Cache::forget(self::NEW_KEY);
    }
};
