<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * The seeders an update runs (appgo:sync): the ones of DatabaseSeeder that are safe on a server that is already in use, in the same
 * order. All of them are idempotent: they add what is missing and take away what the code retired, and leave what an admin changed.
 */
class UpdateSyncSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(DatabaseSeeder::steps(freshInstall: false));
    }
}
