<?php

namespace Modules\Gifts\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * gifts.img = '1.png': the form default for an image left empty on save, never a real upload; matched by value, under any row id.
 * The part of the old base Database\Seeders\CatalogAssetFixSeeder (an exact-value, table-guarded, idempotent clean-up of catalog rows that
 * point at a file that never existed) that is this feature's. Listed in feature.json slots.data.seeders, so db:seed and feature:install run it.
 */
class GiftCatalogAssetFixSeeder extends Seeder
{
    public function run(): void
    {
        if (Schema::hasTable('gifts')) {
            DB::table('gifts')->where('img', '1.png')->update(['img' => '', 'updated_at' => now()]);
        }
    }
}
