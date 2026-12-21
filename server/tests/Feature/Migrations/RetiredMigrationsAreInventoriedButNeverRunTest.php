<?php

namespace Tests\Feature\Migrations;

use Tests\TestCase;

/**
 * database/migrations/retired/<slug>/ holds the migrations of a feature that was removed with its code (salary_withdrawal, owner 11-13). A
 * migration can never vanish from the inventory (tools/migrations/inventory.php: name + bytes), and its tables stay on the servers that have
 * them, so the files keep their names and bytes there. Laravel reads only the top level of a migrations folder, so they never run: a fresh
 * install does not create the removed feature's tables or its menu and permission rows.
 */
final class RetiredMigrationsAreInventoriedButNeverRunTest extends TestCase
{
    private const SALARY_WITHDRAWAL_TABLES = ['earning_withdrawal_requests', 'pending_earning_withdrawal_requests', 'admin_checks', 'agency_earning_transfers',
        'salary_requests', 'pending_salary_requests', 'agency_transfer_salaries'];

    /** @return array<string, string> name => path of every retired migration */
    private static function retired(): array
    {
        $out = [];
        foreach (glob(base_path('database/migrations/retired/*/*.php')) ?: [] as $file) {
            $out[basename($file, '.php')] = $file;
        }

        return $out;
    }

    /** @return array<string, string> name => path of every migration `php artisan migrate` runs on this install */
    private function run_list(): array
    {
        $migrator = $this->app->make('migrator');

        return $migrator->getMigrationFiles(array_merge([database_path('migrations')], $migrator->paths()));
    }

    public function test_the_fifteen_salary_withdrawal_migrations_are_retired_with_their_inventory_hash(): void
    {
        require_once base_path('tools/migrations/inventory.php');
        $inventory = \MigrationInventory::load(base_path())['migrations'];
        $retired = array_filter(self::retired(), fn ($path) => str_contains(str_replace('\\', '/', $path), '/retired/salary_withdrawal/'));

        $this->assertCount(15, $retired);
        foreach ($retired as $name => $path) {
            $this->assertArrayHasKey($name, $inventory, "{$name} left the inventory");
            $this->assertSame($inventory[$name], \MigrationInventory::hash($path), "{$name} changed bytes");
        }
        $this->assertSame([], \MigrationInventory::compare(base_path(), \MigrationInventory::load(base_path())));
    }

    public function test_migrate_never_runs_a_retired_migration(): void
    {
        $retired = self::retired();
        $this->assertNotEmpty($retired);

        $runs = $this->run_list();
        $this->assertNotEmpty($runs, 'the migrator found nothing: the check would pass on nothing');
        $this->assertSame([], array_values(array_intersect(array_keys($retired), array_keys($runs))), 'a retired migration is in the list `migrate` runs');
        foreach ($runs as $path) {
            $this->assertStringNotContainsString('/retired/', str_replace('\\', '/', $path));
        }
    }

    public function test_no_migration_that_runs_creates_a_table_of_the_removed_add_on(): void
    {
        $creates = [];
        // what migrate runs here, and what it would run with every feature installed
        $files = $this->run_list();
        foreach (glob(base_path('Modules/*/Database/Migrations/*.php')) ?: [] as $file) {
            $files[basename($file, '.php') . ' (' . basename(dirname($file, 3)) . ')'] = $file;
        }
        foreach ($files as $name => $path) {
            $source = (string) file_get_contents($path);
            foreach (self::SALARY_WITHDRAWAL_TABLES as $table) {
                if (preg_match('/Schema::create\(\s*[\'"]' . preg_quote($table, '/') . '[\'"]|CREATE TABLE (?:IF NOT EXISTS )?`?' . preg_quote($table, '/') . '\b/i', $source)) {
                    $creates[] = "{$name} -> {$table}";
                }
            }
        }

        $this->assertSame([], $creates, 'a fresh install would create a table of the removed salary withdrawal add-on');
    }
}
