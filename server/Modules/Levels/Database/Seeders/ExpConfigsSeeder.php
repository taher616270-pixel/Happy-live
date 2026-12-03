<?php

namespace Modules\Levels\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * The experience percentages the levels engine reads from `configs` (exp_charge_percentage), 1. Without them
 * the first my-data of a fresh install dies on an undefined key. Insert-if-missing: a value an operator changed from the panel is never touched.
 * Listed in feature.json slots.data.seeders, so db:seed and feature:install run it.
 */
class ExpConfigsSeeder extends Seeder
{
    public const NAMES = ['exp_charge_percentage'];

    public function run(): void
    {
        $now = now();
        $existing = DB::table('configs')->whereIn('name', self::NAMES)->pluck('name')->flip();

        $rows = [];
        foreach (self::NAMES as $name) {
            if (! $existing->has($name)) {
                $rows[] = ['name' => $name, 'value' => '1', 'desc' => null, 'created_at' => $now, 'updated_at' => $now];
            }
        }

        if ($rows !== []) {
            DB::table('configs')->insert($rows);
        }
    }
}
