<?php

namespace App\Console\Commands;

use Database\Seeders\PlatformAdminSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Creates the first panel account only. Existing accounts and passwords are never modified.
 */
class PlatformAdminInstall extends Command
{
    protected $signature = 'admin:install';

    protected $description = 'Create the first panel account without modifying existing accounts';

    public function handle(): int
    {
        try {
            // Report the account that can actually sign in to /admin, not merely
            // the first row (which may belong to another portal or be soft-deleted).
            $existing = DB::table('admin_users')
                ->where('type', 'employee')
                ->whereNull('deleted_at')
                ->orderBy('id')
                ->first(['id', 'email', 'type']);

            if ($existing !== null) {
                $email = (string) ($existing->email ?? 'unknown');
                $this->info("ADMIN EXISTS: id={$existing->id} email={$email} type={$existing->type} active=yes");
                return self::SUCCESS;
            }

            $any = DB::table('admin_users')->orderBy('id')->first(['id', 'email', 'type', 'deleted_at']);
            if ($any !== null) {
                $email = (string) ($any->email ?? 'unknown');
                $type = (string) ($any->type ?? 'null');
                $deleted = $any->deleted_at ? 'yes' : 'no';
                $this->warn("ADMIN ROW FOUND BUT NOT ELIGIBLE FOR /admin: id={$any->id} email={$email} type={$type} deleted={$deleted}");
                $this->warn('No account or existing data was changed.');
                return self::SUCCESS;
            }

            $seeder = new PlatformAdminSeeder();
            $seeder->setCommand($this);
            $seeder->run();

            $created = DB::table('admin_users')
                ->where('type', 'employee')
                ->whereNull('deleted_at')
                ->orderBy('id')
                ->first(['id', 'email', 'type']);

            if ($created === null) {
                throw new \RuntimeException('PlatformAdminSeeder finished but no active employee account exists in admin_users.');
            }

            $email = (string) ($created->email ?? 'unknown');
            $this->info("ADMIN CREATED: id={$created->id} email={$email} type={$created->type} active=yes");
            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error('ADMIN INSTALL FAILED: ' . $e->getMessage());
            return self::FAILURE;
        }
    }
}
