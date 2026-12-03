<?php

declare(strict_types=1);

namespace Tests\Feature\Sync;

use App\Console\Commands\SyncingMigrateCommand;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\PlatformAdminSeeder;
use Database\Seeders\TranslationKeysSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Database\Console\Migrations\MigrateCommand;
use Tests\TestCase;

/**
 * An update brings the rows that live in code by itself (appgo:sync, and the end of `migrate` on an existing install), while a
 * first install keeps its own steps (the first panel account and the first load of the translations).
 */
final class UpdateSyncTest extends TestCase
{
    public function test_a_fresh_install_seeds_the_first_account_and_the_translations_and_an_update_does_not(): void
    {
        $fresh = DatabaseSeeder::steps(freshInstall: true);
        $update = DatabaseSeeder::steps(freshInstall: false);

        $this->assertContains(PlatformAdminSeeder::class, $fresh);
        $this->assertContains(TranslationKeysSeeder::class, $fresh);
        $this->assertNotContains(PlatformAdminSeeder::class, $update);
        $this->assertNotContains(TranslationKeysSeeder::class, $update);

        // everything else is the same list in the same order: the menu and the permission tree are in the update
        $this->assertSame(
            array_values(array_diff($fresh, [PlatformAdminSeeder::class, TranslationKeysSeeder::class])),
            $update,
        );
        $this->assertContains(\Database\Seeders\AdminMenuRebuildSeeder::class, $update);
    }

    public function test_migrate_syncs_only_a_plain_migrate_on_an_existing_install_and_the_manual_command_exists(): void
    {
        $this->assertTrue(SyncingMigrateCommand::syncApplies(['force' => true], underTests: false));
        $this->assertTrue(SyncingMigrateCommand::syncApplies(['path' => [], 'pretend' => false, 'seed' => false, 'database' => null], underTests: false));

        // a feature's own migrate --path, a dry run, migrate --seed (which seeds by itself) and another connection do not sync
        foreach ([['path' => ['x']], ['pretend' => true], ['seed' => true], ['database' => 'other']] as $options) {
            $this->assertFalse(SyncingMigrateCommand::syncApplies($options, underTests: false), json_encode($options));
        }

        // never under the test runner itself, so RefreshDatabase and the other tests that migrate are not slowed down
        $this->assertFalse(SyncingMigrateCommand::syncApplies([], underTests: true));

        // the container hands out the syncing command for `migrate`, and the manual command is registered
        $this->assertInstanceOf(SyncingMigrateCommand::class, $this->app->make(MigrateCommand::class));
        $this->assertArrayHasKey('appgo:sync', Artisan::all());
    }
}
