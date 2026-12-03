<?php

namespace Modules\Wallet\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * The platform rate the money screens and the withdrawal read from `configs`: one_usd_value_in_coins, 10,000 on a fresh install (the history migration seeds the same number first).
 * Insert-if-missing: a value an operator changed from the panel is never touched.
 * Listed in feature.json slots.data.seeders, so db:seed and feature:install run it.
 */
class CoinRateConfigSeeder extends Seeder
{
    public function run(): void
    {
        if (DB::table('configs')->where('name', 'one_usd_value_in_coins')->exists()) {
            return;
        }

        DB::table('configs')->insert(['name' => 'one_usd_value_in_coins', 'value' => (string) \Modules\Wallet\Support\CoinRate::SEED, 'desc' => null, 'created_at' => now(), 'updated_at' => now()]);
    }
}
