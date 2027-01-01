<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The VIP feature's app switch is the app_features row 'vip' (a feature's switch is its own slug). Until now the row was
 * called 'vips' (planted by the base seeder, then by 2026_09_14_120000_seed_missing_gated_app_feature_rows).
 *
 * A server that has the 'vips' row keeps its state: the row is renamed in place (open stays open, closed stays closed), so a
 * customer who closed the VIP does not see it reopen. Rename only when 'vip' does not exist yet; if both exist the owner (or
 * feature:install) already made 'vip' and it is never touched, and the old row is left alone.
 *
 * A server that HAD the VIP but has neither row (the base seeder never ran) gets 'vip' OPEN, so nothing changes for the users and
 * the owner can see and close it. Only on a server whose VIP tables were created in an earlier batch: in feature:install's own run
 * the tables are created in this same batch and the install creates the row CLOSED.
 */
return new class extends Migration {
    private const FIRST = '2023_02_08_225348_create_o_vips_table';

    public function up(): void
    {
        if (! DB::table('app_features')->where('slug', 'vip')->exists()) {
            $old = DB::table('app_features')->where('slug', 'vips')->first();
            if ($old !== null) {
                DB::table('app_features')->where('id', $old->id)->update(['slug' => 'vip', 'updated_at' => now()]);
            } elseif ($this->hadTheVipBefore()) {
                DB::table('app_features')->insertOrIgnore([
                    'name' => 'Vip Feature',
                    'name_ar' => 'ميزة الـ VIP',
                    'slug' => 'vip',
                    'status' => 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        foreach (['vip', 'vips'] as $slug) {
            Cache::forget("app_feature_status_{$slug}");
        }
    }

    private function hadTheVipBefore(): bool
    {
        $createdIn = DB::table('migrations')->where('migration', self::FIRST)->value('batch');
        $latest = DB::table('migrations')->max('batch');

        return $createdIn !== null && (int) $createdIn < (int) $latest;
    }

    public function down(): void
    {
        // nothing to undo: the row is the owner's switch from now on
    }
};
