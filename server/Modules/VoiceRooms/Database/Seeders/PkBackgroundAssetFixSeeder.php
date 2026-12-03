<?php

namespace Modules\VoiceRooms\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * configs pk_background = 'eagle-t/cion.png': the only row with this value, a never-uploaded value for the room settings' PK Background.
 * The part of the old base Database\Seeders\CatalogAssetFixSeeder (an exact-value, table-guarded, idempotent clean-up of catalog rows that
 * point at a file that never existed) that is this feature's. Listed in feature.json slots.data.seeders, so db:seed and feature:install run it.
 */
class PkBackgroundAssetFixSeeder extends Seeder
{
    public function run(): void
    {
        DB::table('configs')
            ->where('name', 'pk_background')
            ->where('value', 'eagle-t/cion.png')
            ->update(['value' => '', 'updated_at' => now()]);
    }
}
