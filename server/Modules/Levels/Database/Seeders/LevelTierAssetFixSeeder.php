<?php

namespace Modules\Levels\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * level_tiers.img (vips.img before the 2026-09-05 rename) = '1.png': the same form default.
 * The part of the old base Database\Seeders\CatalogAssetFixSeeder (an exact-value, table-guarded, idempotent clean-up of catalog rows that
 * point at a file that never existed) that is this feature's. Listed in feature.json slots.data.seeders, so db:seed and feature:install run it.
 */
class LevelTierAssetFixSeeder extends Seeder
{
    public function run(): void
    {
        // Table renamed vips -> level_tiers (owner 2026-09-05). This seeder
        // also runs from inside a migration dated before that rename, when
        // only the old name exists yet - resolve whichever is actually there.
        $levelTierTable = Schema::hasTable('level_tiers') ? 'level_tiers' : 'vips';
        if (Schema::hasTable($levelTierTable)) {
            DB::table($levelTierTable)->where('img', '1.png')->update(['img' => '', 'updated_at' => now()]);
        }
    }
}
