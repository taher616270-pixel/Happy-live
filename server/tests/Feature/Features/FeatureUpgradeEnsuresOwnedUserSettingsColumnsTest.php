<?php

declare(strict_types=1);

namespace Tests\Feature\Features;

use App\Features\FeatureInstaller;
use App\Features\FirstPartyCatalogue;
use App\Features\OctaneReloader;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\TestCase;

/**
 * feature:upgrade moves the features one at a time, in folder order. A feature that comes later may ship an old migration that drops a
 * user_settings column an earlier one owns and has just added (Mall's drop of show_entrance after Gifts brought it back), and the
 * app then fails on the missing column. After the whole run, and after feature:install, every installed feature's own columns that
 * the table lacks are added with the declared default; nothing is dropped or changed.
 *
 * Fixture "Ga" (jtoa) owns user_settings.jt_own; fixture "Mb" (jtob) is upgraded to a version whose legacy migration drops it.
 */
final class FeatureUpgradeEnsuresOwnedUserSettingsColumnsTest extends TestCase
{
    private string $root;

    private const DROP = '2026_11_07_100000_jtob_drop_the_old_switch';

    private const BACKUP = 'jt_user_settings_backup';

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir() . '/upgrade-owned-cols-' . bin2hex(random_bytes(5));
        mkdir($this->root . '/feature-tree', 0777, true);
        file_put_contents($this->root . '/modules_statuses.json', '{}');
        config(['modules.activators.file.statuses-file' => $this->root . '/modules_statuses.json']);
        $this->app->instance(OctaneReloader::class, new class() extends OctaneReloader {
            protected function running(): bool
            {
                return false;
            }
        });
        $this->dropColumn();
    }

    protected function tearDown(): void
    {
        $this->dropColumn();
        Schema::dropIfExists(self::BACKUP);
        foreach (['jt_txt', 'jt_bad'] as $extra) {
            if (Schema::hasColumn('user_settings', $extra)) {
                Schema::table('user_settings', fn ($t) => $t->dropColumn($extra));
            }
        }
        DB::table('migrations')->whereIn('migration', ['2026_10_11_900000_jtoa_add', '2026_10_11_900000_jtob_first', self::DROP])->delete();
        DB::table('app_features')->whereIn('slug', ['jtoa', 'jtob'])->delete();
        $this->rm($this->root);
        parent::tearDown();
    }

    private function dropColumn(): void
    {
        if (Schema::hasColumn('user_settings', 'jt_own')) {
            Schema::table('user_settings', fn ($t) => $t->dropColumn('jt_own'));
        }
    }

    private function rm(string $p): void
    {
        if (is_dir($p)) {
            foreach (scandir($p) as $f) {
                if ($f !== '.' && $f !== '..') {
                    $this->rm($p . '/' . $f);
                }
            }
            @rmdir($p);
        } elseif (is_file($p)) {
            @unlink($p);
        }
    }

    private function migration(string $dir, string $name, string $up): void
    {
        file_put_contents($this->root . "/feature-tree/{$dir}/Database/Migrations/{$name}.php", "<?php\n\nuse Illuminate\\Database\\Migrations\\Migration;\nuse Illuminate\\Support\\Facades\\Schema;\nuse Illuminate\\Support\\Facades\\DB;\n\nreturn new class extends Migration {\n    public function up(): void\n    {\n{$up}\n    }\n\n    public function down(): void\n    {\n    }\n};\n");
    }

    private function manifest(string $slug, string $version, array $legacy = []): void
    {
        $dir = $slug === 'jtoa' ? 'Ga' : 'Mb';
        file_put_contents($this->root . "/feature-tree/{$dir}/feature.json", json_encode([
            'contract' => '2.1', 'slug' => $slug, 'kind' => 'feature', 'version' => $version,
            'name' => ['key' => "{$slug}::feature.name"], 'description' => ['key' => "{$slug}::feature.description"],
            'slots' => ['data' => $legacy === [] ? ['tables' => []] : ['legacy_migrations' => $legacy]],
        ]));
        \Tests\Support\FeatureFixture::complete($this->root . "/feature-tree/{$dir}");
    }

    /** the allowlist the upgrade runs with: Mb's drop of jt_own by name, or none */
    private bool $allowMbDrop = false;

    /** the allowlist entry also says where the saved zeros are */
    private bool $restoreFromBackup = false;

    private function installer(): FeatureInstaller
    {
        $hash = fn (string $d) => FirstPartyCatalogue::contentHash($this->root . '/feature-tree/' . $d);
        $catalogue = (new FirstPartyCatalogue(['jtoa' => ['module' => null, 'sha256' => null], 'jtob' => ['module' => null, 'sha256' => null]]))
            ->with('jtoa', 'Ga', $hash('Ga'))
            ->with('jtob', 'Mb', $hash('Mb'));

        return (new FeatureInstaller($this->root . '/feature-tree', $this->root . '/modules_statuses.json', null, $catalogue))
            ->allowOwnerMovedDropsWith($this->allowMbDrop ? [[
                'slug' => 'jtob', 'migration' => self::DROP, 'table' => 'user_settings', 'column' => 'jt_own', 'reason' => 'ownership moved to jtoa',
            ] + ($this->restoreFromBackup ? ['restore' => ['backup' => self::BACKUP, 'value' => 0]] : [])] : []);
    }

    private function gaOwnsTheColumn(): void
    {
        mkdir($this->root . '/feature-tree/Ga/Database/Migrations', 0777, true);
        mkdir($this->root . '/feature-tree/Mb/Database/Migrations', 0777, true);
        file_put_contents($this->root . '/feature-tree/Ga/Database/user-settings-columns.json', json_encode(['columns' => [
            'jt_own' => ['owner' => 'jtoa', 'type' => 'tinyint', 'unsigned' => false, 'length' => null, 'precision' => null, 'nullable' => true, 'default' => '1'],
        ]]));
        $this->manifest('jtoa', '1.0.0');
        $this->migration('Ga', '2026_10_11_900000_jtoa_add', "        if (! Schema::hasColumn('user_settings', 'jt_own')) {\n            DB::statement('ALTER TABLE `user_settings` ADD COLUMN `jt_own` tinyint(1) DEFAULT 1');\n        }");
        $this->manifest('jtob', '1.0.0');
        $this->migration('Mb', '2026_10_11_900000_jtob_first', '        // nothing');
    }

    /** Ga owns jt_own (adds it), Mb is installed at 1.0.0, then updated to 1.1.0 whose old migration drops the column */
    private function installedThenMbDrops(): void
    {
        $this->gaOwnsTheColumn();
        $this->installer()->apply($this->installer()->plan('jtoa'));
        $this->installer()->apply($this->installer()->plan('jtob'));
        $this->assertTrue(Schema::hasColumn('user_settings', 'jt_own'));

        $this->manifest('jtob', '1.1.0', [self::DROP]);
        $this->migration('Mb', self::DROP, "        if (Schema::hasColumn('user_settings', 'jt_own')) {\n            DB::statement('ALTER TABLE `user_settings` DROP COLUMN `jt_own`');\n        }");
        $this->app->bind(FeatureInstaller::class, fn ($app, array $params) => $this->installer());
    }

    private function defaultOf(): string
    {
        return (string) DB::selectOne("SELECT COLUMN_DEFAULT AS d FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'user_settings' AND column_name = 'jt_own'")->d;
    }

    public function test_the_listed_drop_passes_both_features_upgrade_and_the_column_is_back(): void
    {
        $this->allowMbDrop = true;
        $this->installedThenMbDrops();

        $exit = Artisan::call('feature:upgrade', ['--all' => true, '--apply' => true], $out = new BufferedOutput());
        $text = $out->fetch();

        $this->assertSame(0, $exit, $text);
        $this->assertStringContainsString('jtob  migrates  ' . self::DROP, $text);
        $this->assertStringNotContainsString('Not upgraded', $text);
        $this->assertSame(1, DB::table('migrations')->where('migration', self::DROP)->count(), 'the drop really ran in this upgrade: ' . $text);
        $this->assertTrue(Schema::hasColumn('user_settings', 'jt_own'), $text);
        $this->assertStringContainsString('user_settings.jt_own', $text);
        $this->assertSame('1', $this->defaultOf());
    }

    public function test_a_drop_that_is_not_on_the_list_is_still_refused(): void
    {
        $this->installedThenMbDrops();

        $exit = Artisan::call('feature:upgrade', ['--all' => true, '--apply' => true], $out = new BufferedOutput());
        $text = $out->fetch();

        $this->assertSame(1, $exit, $text);
        $this->assertStringContainsString('changed existing base structure', $text);
        $this->assertStringContainsString('jt_own', $text);
        $this->assertStringContainsString('Not upgraded: jtob', $text);
        // the migration took the column and the upgrade says "restore from the backup": the ensure must not put an empty column back over that
        $this->assertStringContainsString('Owned user_settings columns were not checked: jtob', $text);
        $this->assertFalse(Schema::hasColumn('user_settings', 'jt_own'), $text);
    }

    public function test_a_list_entry_for_another_migration_or_column_does_not_cover_the_drop(): void
    {
        $this->installedThenMbDrops();
        $this->app->bind(FeatureInstaller::class, fn ($app, array $params) => $this->installer()->allowOwnerMovedDropsWith([
            ['slug' => 'jtob', 'migration' => '2026_01_01_000000_another_one', 'table' => 'user_settings', 'column' => 'jt_own', 'reason' => 'x'],
            ['slug' => 'jtob', 'migration' => self::DROP, 'table' => 'user_settings', 'column' => 'jt_other', 'reason' => 'x'],
            ['slug' => 'jtoa', 'migration' => self::DROP, 'table' => 'user_settings', 'column' => 'jt_own', 'reason' => 'x'],
        ]));

        $exit = Artisan::call('feature:upgrade', ['--all' => true, '--apply' => true], $out = new BufferedOutput());

        $this->assertSame(1, $exit, $out->fetch());
    }

    public function test_a_dry_run_adds_nothing(): void
    {
        $this->installedThenMbDrops();
        $this->dropColumn();

        $exit = Artisan::call('feature:upgrade', ['--all' => true], $out = new BufferedOutput());
        $text = $out->fetch();

        $this->assertSame(0, $exit, $text);
        $this->assertStringContainsString('would add the owned column  user_settings.jt_own', $text);
        $this->assertFalse(Schema::hasColumn('user_settings', 'jt_own'));
    }

    public function test_running_the_step_twice_changes_nothing(): void
    {
        $this->installedThenMbDrops();
        $installer = $this->installer();
        $this->dropColumn();

        $this->assertSame(['user_settings.jt_own'], $installer->ensureOwnedUserSettingsColumns());
        $this->assertSame([], $installer->ensureOwnedUserSettingsColumns());
        $this->assertSame([], $installer->ensureOwnedUserSettingsColumns());
        $this->assertTrue(Schema::hasColumn('user_settings', 'jt_own'));
    }

    public function test_a_column_that_exists_keeps_its_value_and_its_definition(): void
    {
        $this->installedThenMbDrops();
        $this->dropColumn();
        DB::statement('ALTER TABLE `user_settings` ADD COLUMN `jt_own` tinyint(1) NULL DEFAULT 5');
        $id = DB::table('user_settings')->insertGetId(['user_id' => null, 'jt_own' => 0]);

        try {
            $this->assertSame([], $this->installer()->ensureOwnedUserSettingsColumns());

            $this->assertSame(0, (int) DB::table('user_settings')->where('id', $id)->value('jt_own'));
            $this->assertSame('5', $this->defaultOf());
        } finally {
            DB::table('user_settings')->where('id', $id)->delete();
        }
    }

    public function test_a_column_the_feature_drops_itself_is_not_brought_back(): void
    {
        $this->installedThenMbDrops();
        $this->manifest('jtoa', '1.1.0', [self::DROP]);
        $this->migration('Ga', self::DROP, "        if (Schema::hasColumn('user_settings', 'jt_own')) {\n            Schema::table('user_settings', fn (\$t) => \$t->dropColumn('jt_own'));\n        }");
        $this->dropColumn();

        $this->assertSame([], $this->installer()->ensureOwnedUserSettingsColumns());
        $this->assertFalse(Schema::hasColumn('user_settings', 'jt_own'));
    }

    public function test_feature_install_ends_with_the_missing_owned_column_added(): void
    {
        $this->gaOwnsTheColumn();
        $this->installer()->apply($this->installer()->plan('jtoa'));
        $this->dropColumn();

        $plan = $this->installer()->plan('jtob');
        $this->assertSame([], $plan['errors']);
        $this->installer()->apply($plan);

        $this->assertTrue(Schema::hasColumn('user_settings', 'jt_own'));
        $this->assertSame('1', $this->defaultOf());
    }

    private function backupTable(array $rows): void
    {
        Schema::create(self::BACKUP, function ($t) {
            $t->unsignedBigInteger('id')->primary();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->tinyInteger('jt_own')->nullable();
        });
        foreach ($rows as $id => $value) {
            DB::table(self::BACKUP)->insert(['id' => $id, 'user_id' => null, 'jt_own' => $value]);
        }
    }

    public function test_the_column_comes_back_with_the_saved_zeros_restored_and_only_those(): void
    {
        $this->allowMbDrop = true;
        $this->restoreFromBackup = true;
        $this->installedThenMbDrops();
        $this->dropColumn();
        $zero = DB::table('user_settings')->insertGetId(['user_id' => null]);
        $plain = DB::table('user_settings')->insertGetId(['user_id' => null]);
        $nullSaved = DB::table('user_settings')->insertGetId(['user_id' => null]);
        $this->backupTable([$zero => 0, $nullSaved => null]);

        try {
            $this->assertSame(['user_settings.jt_own'], $this->installer()->ensureOwnedUserSettingsColumns());

            $this->assertSame(0, (int) DB::table('user_settings')->where('id', $zero)->value('jt_own'), 'the person who had switched it off stays off');
            $this->assertSame(1, (int) DB::table('user_settings')->where('id', $plain)->value('jt_own'), 'no choice of its own: on');
            $this->assertSame(1, (int) DB::table('user_settings')->where('id', $nullSaved)->value('jt_own'), 'a saved NULL was never a choice');

            DB::table('user_settings')->where('id', $zero)->update(['jt_own' => 1]);
            $this->assertSame([], $this->installer()->ensureOwnedUserSettingsColumns());
            $this->assertSame(1, (int) DB::table('user_settings')->where('id', $zero)->value('jt_own'), 'a column that is there is never touched again: a person who switched back on stays on');
        } finally {
            DB::table('user_settings')->whereIn('id', [$zero, $plain, $nullSaved])->delete();
        }
    }

    public function test_a_run_where_the_listed_drop_ran_after_the_owner_keeps_the_choice_of_a_person_who_switched_it_off(): void
    {
        // the real order: the owner (Gifts) brought the column back and its migration found no backup table yet, the store (Mall) then saved the 0
        // to the backup and dropped the column, and the ensure step brings the column back: the saved 0 is still 0
        $this->allowMbDrop = true;
        $this->restoreFromBackup = true;
        $this->installedThenMbDrops();
        $zero = DB::table('user_settings')->insertGetId(['user_id' => null, 'jt_own' => 0]);
        $this->backupTable([$zero => 0]);
        $this->migration('Mb', self::DROP, "        if (Schema::hasColumn('user_settings', 'jt_own')) {\n            DB::statement('ALTER TABLE `user_settings` DROP COLUMN `jt_own`');\n        }");

        try {
            $exit = Artisan::call('feature:upgrade', ['--all' => true, '--apply' => true], $out = new BufferedOutput());

            $this->assertSame(0, $exit, $out->fetch());
            $this->assertTrue(Schema::hasColumn('user_settings', 'jt_own'));
            $this->assertSame(0, (int) DB::table('user_settings')->where('id', $zero)->value('jt_own'));
        } finally {
            DB::table('user_settings')->where('id', $zero)->delete();
        }
    }

    public function test_the_install_guard_lets_the_listed_drop_through_on_a_column_that_holds_data_and_refuses_it_otherwise(): void
    {
        foreach ([true, false] as $listed) {
            $this->tearDown();
            $this->setUp();
            $this->allowMbDrop = $listed;
            $this->gaOwnsTheColumn();
            $this->installer()->apply($this->installer()->plan('jtoa'));
            $id = DB::table('user_settings')->insertGetId(['user_id' => null]);   // jt_own = 1 (the default): the column holds data
            $this->manifest('jtob', '1.1.0', [self::DROP]);
            $this->migration('Mb', self::DROP, "        if (Schema::hasColumn('user_settings', 'jt_own')) {\n            DB::statement('ALTER TABLE `user_settings` DROP COLUMN `jt_own`');\n        }");

            try {
                $installer = $this->installer();
                if ($listed) {
                    $installer->apply($installer->plan('jtob'));
                    $this->assertSame(1, DB::table('migrations')->where('migration', self::DROP)->count(), 'the listed drop ran in the install');
                    $this->assertTrue(Schema::hasColumn('user_settings', 'jt_own'), 'and the ensure at the end of the install put the column back');
                } else {
                    try {
                        $installer->apply($installer->plan('jtob'));
                        $this->fail('a drop that is not listed must be refused on a column that holds data');
                    } catch (\App\Features\FeatureInstallRefused $e) {
                        $this->assertStringContainsString('jt_own holds data', $e->getMessage());
                        $this->assertTrue(Schema::hasColumn('user_settings', 'jt_own'), 'nothing was dropped');
                    }
                }
            } finally {
                DB::table('user_settings')->where('id', $id)->delete();
            }
        }
    }

    public function test_a_column_that_cannot_be_added_does_not_stop_the_next_one_nor_the_install(): void
    {
        $this->gaOwnsTheColumn();
        file_put_contents($this->root . '/feature-tree/Ga/Database/user-settings-columns.json', json_encode(['columns' => [
            'jt_bad' => ['owner' => 'jtoa', 'type' => 'varchar', 'length' => 70000, 'nullable' => true],
            'jt_own' => ['owner' => 'jtoa', 'type' => 'tinyint', 'length' => null, 'nullable' => true, 'default' => '1'],
        ]]));
        $this->manifest('jtoa', '1.0.0');
        $this->installer()->apply($this->installer()->plan('jtoa'));
        $this->dropColumn();

        $installer = $this->installer();
        $done = $installer->apply($installer->plan('jtob'));

        $this->assertTrue(Schema::hasColumn('user_settings', 'jt_own'), 'the good column was added after the bad one failed');
        $this->assertArrayHasKey('user_settings.jt_bad', $done['owned_columns_failed']);
        $this->assertContains('jtob', $done['installed'], 'the install went on to the refresh, the translations and the hooks');
    }

    public function test_a_feature_whose_build_fails_the_signature_check_gets_no_columns(): void
    {
        $this->gaOwnsTheColumn();
        $this->installer()->apply($this->installer()->plan('jtoa'));
        $installer = $this->installer();
        $this->dropColumn();
        file_put_contents($this->root . '/feature-tree/Ga/Database/Migrations/2026_10_11_900001_tampered.php', "<?php\n// changed after the build was signed\n");

        $this->assertNotNull($installer->signatureProblem('jtoa'));
        $this->assertSame([], $installer->ensureOwnedUserSettingsColumns());
        $this->assertFalse(Schema::hasColumn('user_settings', 'jt_own'));
    }

    public function test_a_text_column_keeps_a_numeric_looking_default_as_text(): void
    {
        $this->gaOwnsTheColumn();
        file_put_contents($this->root . '/feature-tree/Ga/Database/user-settings-columns.json', json_encode(['columns' => [
            'jt_txt' => ['owner' => 'jtoa', 'type' => 'varchar', 'length' => 10, 'nullable' => true, 'default' => '007'],
        ]]));
        $this->manifest('jtoa', '1.0.0');
        $this->installer()->apply($this->installer()->plan('jtoa'));
        if (Schema::hasColumn('user_settings', 'jt_txt')) {
            Schema::table('user_settings', fn ($t) => $t->dropColumn('jt_txt'));
        }

        $this->assertSame(['user_settings.jt_txt'], $this->installer()->ensureOwnedUserSettingsColumns());
        $this->assertSame('007', (string) DB::selectOne("SELECT COLUMN_DEFAULT AS d FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'user_settings' AND column_name = 'jt_txt'")->d);
    }
}
