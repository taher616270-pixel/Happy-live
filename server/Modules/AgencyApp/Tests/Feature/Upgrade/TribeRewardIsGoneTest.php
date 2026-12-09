<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Tests\Feature\Upgrade;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Owner 11-24: the agency prizes are the ranking's (the Agency board of the ranking prizes, paid to the agency owner's bag), with no copy of their own.
 * The old tribe rewards add-on (Modules/TribeReward: its periods, places and prizes, its own agency ranking, its distribution job and the members' send
 * button) is removed with its code. No route of it is left (app or panel), none of its classes can be loaded, its name stays reserved, its nine
 * migrations are kept retired (inventoried, never run, so a fresh install creates none of its tables). Its gates: TribeRewardGatesAreRetiredTest.
 */
final class TribeRewardIsGoneTest extends TestCase
{
    use DatabaseTransactions;

    private const TABLES = ['tribe_periods', 'tribe_tops', 'tribe_rewards', 'agency_rewards'];

    /** the uris of the add-on: the app's ranking, rewards and send doors, and the three panel screens */
    private const URIS = ['tribes/general', 'tribes/ranking', 'tribes/rewards', 'agencies/rewards/{id}/send', 'tribe_periods', 'tribe_tops/{tribe_period_id}', 'tribe_rewards/{tribe_top_id}'];

    /** @return array<string, string> name => path of the add-on's retired migrations */
    private static function retired(): array
    {
        $out = [];
        foreach (glob(base_path('database/migrations/retired/tribe_reward/*.php')) ?: [] as $file) {
            $out[basename($file, '.php')] = $file;
        }

        return $out;
    }

    public function test_no_route_of_the_add_on_is_left(): void
    {
        $left = [];
        foreach (Route::getRoutes() as $route) {
            $uri = ltrim((string) $route->uri(), '/');
            foreach (self::URIS as $gone) {
                if ($uri === $gone || str_ends_with($uri, '/' . $gone) || str_contains($uri, '/' . $gone . '/') || str_starts_with($uri, $gone . '/')) {
                    $left[] = implode('|', $route->methods()) . ' ' . $uri;
                }
            }
        }

        $this->assertSame([], $left);
    }

    public function test_no_class_of_the_add_on_is_left_and_its_name_stays_reserved(): void
    {
        $this->assertDirectoryDoesNotExist(base_path('Modules/TribeReward'));
        // no file of the app names a class of it (class_exists would only ask a classmap that may be older than this tree)
        $named = [];
        foreach (['app', 'Modules', 'routes', 'config', 'database/migrations'] as $dir) {
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($dir), \FilesystemIterator::SKIP_DOTS));
            foreach ($files as $file) {
                if ($file->getExtension() === 'php' && ! str_contains(str_replace('\\', '/', $file->getPathname()), '/Tests/')
                    && str_contains((string) file_get_contents($file->getPathname()), 'Modules\\TribeReward\\')) {
                    $named[] = $file->getPathname();
                }
            }
        }
        $this->assertSame([], $named);

        $reserved = json_decode((string) file_get_contents(base_path('app/Features/reserved-slugs.json')), true);
        $this->assertContains('tribe_reward', $reserved['slugs'], 'a removed name is never given to something else');
    }

    public function test_its_nine_migrations_are_retired_with_their_inventory_hash_and_never_run(): void
    {
        require_once base_path('tools/migrations/inventory.php');
        $inventory = \MigrationInventory::load(base_path())['migrations'];
        $retired = self::retired();

        $this->assertCount(9, $retired);
        foreach ($retired as $name => $path) {
            $this->assertArrayHasKey($name, $inventory, "{$name} left the inventory");
            $this->assertSame($inventory[$name], \MigrationInventory::hash($path), "{$name} changed bytes");
        }

        $migrator = $this->app->make('migrator');
        $runs = $migrator->getMigrationFiles(array_merge([database_path('migrations')], $migrator->paths()));
        $this->assertNotEmpty($runs, 'the migrator found nothing: the check would pass on nothing');
        $this->assertSame([], array_values(array_intersect(array_keys($retired), array_keys($runs))), 'a retired migration is in the list `migrate` runs');
    }

    public function test_no_migration_that_runs_creates_a_table_of_the_removed_add_on(): void
    {
        $migrator = $this->app->make('migrator');
        $files = $migrator->getMigrationFiles(array_merge([database_path('migrations')], $migrator->paths()));
        // and what it would run with every feature installed
        foreach (glob(base_path('Modules/*/Database/Migrations/*.php')) ?: [] as $file) {
            $files[basename($file, '.php') . ' (' . basename(dirname($file, 3)) . ')'] = $file;
        }
        $creates = [];
        foreach ($files as $name => $path) {
            $source = (string) file_get_contents($path);
            foreach (self::TABLES as $table) {
                if (preg_match('/Schema::create\(\s*[\'"]' . preg_quote($table, '/') . '[\'"]|CREATE TABLE (?:IF NOT EXISTS )?`?' . preg_quote($table, '/') . '\b/i', $source)) {
                    $creates[] = "{$name} -> {$table}";
                }
            }
        }

        $this->assertSame([], $creates, 'a fresh install would create a table of the removed tribe rewards add-on');
    }
}
