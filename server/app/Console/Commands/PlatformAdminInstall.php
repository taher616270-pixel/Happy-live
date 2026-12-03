<?php

namespace App\Console\Commands;

use Database\Seeders\PlatformAdminSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Replaces the panel package's own `admin:install`, which seeds a fixed `admin` account with the password `admin`. This one creates
 * the first panel account through PlatformAdminSeeder only (no default password), and does nothing when an account already exists.
 */
class PlatformAdminInstall extends Command
{
    protected $signature = 'admin:install';

    protected $description = 'Create the first panel account (password from ADMIN_INITIAL_PASSWORD, or generated and shown once)';

    public function handle(): int
    {
        if (DB::table('admin_users')->exists()) {
            $this->info('A panel account already exists - nothing was created and no password was changed.');

            return self::SUCCESS;
        }

        $seeder = new PlatformAdminSeeder();
        $seeder->setCommand($this);
        $seeder->run();

        return self::SUCCESS;
    }
}
