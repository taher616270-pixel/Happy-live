<?php

declare(strict_types=1);

namespace Tests\Feature\Features;

use App\Features\FeatureInstaller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * F3: feature:install plans first, applies only a clean plan, only runs the feature's own migrations and leaves
 * the feature CLOSED. Modules live in a throw-away folder; the tables it creates are dropped in tearDown.
 */
final class FeatureInstallerTest extends TestCase
{
    private string $root;

    /** @var string[] */
    private array $tables = [];

    /** @var string[] */
    private array $migrationNames = [];

    /** @var string[] */
    private array $switches = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir() . '/feature-installer-' . bin2hex(random_bytes(5));
        mkdir($this->root . '/Modules', 0777, true);
        file_put_contents($this->root . '/modules_statuses.json', '{}');
    }

    protected function tearDown(): void
    {
        Schema::disableForeignKeyConstraints();
        foreach ($this->tables as $t) {
            Schema::dropIfExists($t);
        }
        Schema::enableForeignKeyConstraints();
        if ($this->migrationNames !== []) {
            DB::table('migrations')->whereIn('migration', $this->migrationNames)->delete();
        }
        if ($this->switches !== []) {
            DB::table('app_features')->whereIn('slug', $this->switches)->delete();
        }
        $this->rm($this->root);
        parent::tearDown();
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

    private function installer(): FeatureInstaller
    {
        return new FeatureInstaller($this->root . '/Modules', $this->root . '/modules_statuses.json');
    }

    private function module(string $dir, string $slug, array $extra = [], ?string $migrationBody = null): void
    {
        mkdir($this->root . "/Modules/{$dir}/Database/Migrations", 0777, true);
        $manifest = array_merge([
            'contract' => '2.1', 'slug' => $slug, 'kind' => 'feature', 'version' => '1.0.0',
            'name' => ['key' => "{$slug}::feature.name"], 'description' => ['key' => "{$slug}::feature.description"],
        ], $extra);
        if ($migrationBody !== null && str_contains($migrationBody, "f_{$slug}__log")) {
            // the contract: a table a migration creates is a table the manifest lists
            $manifest['slots']['data']['tables'] = array_values(array_unique(array_merge($manifest['slots']['data']['tables'] ?? [], ["f_{$slug}__log"])));
        }
        file_put_contents($this->root . "/Modules/{$dir}/feature.json", json_encode($manifest));
        \Tests\Support\FeatureFixture::complete($this->root . "/Modules/{$dir}");
        $this->switches[] = $manifest['app_switch'] ?? $slug;
        if ($migrationBody !== null) {
            $name = '2026_10_11_900000_create_' . $slug . '_tables';
            $this->migrationNames[] = $name;
            file_put_contents($this->root . "/Modules/{$dir}/Database/Migrations/{$name}.php", "<?php\n\nuse Illuminate\\Database\\Migrations\\Migration;\nuse Illuminate\\Database\\Schema\\Blueprint;\nuse Illuminate\\Support\\Facades\\DB;\nuse Illuminate\\Support\\Facades\\Schema;\n\nreturn new class extends Migration {\n    public function up(): void\n    {\n{$migrationBody}\n    }\n\n    public function down(): void\n    {\n        Schema::dropIfExists('f_{$slug}__log');\n    }\n};\n");
        }
    }

    private function createTableBody(string $slug): string
    {
        $this->tables[] = "f_{$slug}__log";

        return "        if (! Schema::hasTable('f_{$slug}__log')) {\n            Schema::create('f_{$slug}__log', function (Blueprint \$t) { \$t->id(); \$t->unsignedBigInteger('user_id')->index(); });\n        }";
    }

    public function test_apply_runs_only_the_feature_migrations_leaves_it_closed_and_is_safe_to_repeat(): void
    {
        $this->module('JtItems', 'jtitems', [], $this->createTableBody('jtitems'));

        $done = $this->installer()->apply($this->installer()->plan('jtitems'));

        $this->assertSame(['jtitems'], $done['installed']);
        $this->assertTrue(Schema::hasTable('f_jtitems__log'));
        $this->assertSame(0, (int) DB::table('app_features')->where('slug', 'jtitems')->value('status'), 'installed CLOSED');
        $this->assertTrue(json_decode(file_get_contents($this->root . '/modules_statuses.json'), true)['JtItems']);

        // the owner opens it; installing again must neither re-run the migration nor close it again
        DB::table('app_features')->where('slug', 'jtitems')->update(['status' => 1]);
        $again = $this->installer()->plan('jtitems');
        $this->assertSame([], $again['steps']['jtitems']['migrations']);
        $this->assertTrue($again['steps']['jtitems']['installed']);
        $this->installer()->apply($again);
        $this->assertSame(1, (int) DB::table('app_features')->where('slug', 'jtitems')->value('status'));
    }

    public function test_a_destructive_migration_is_refused_before_anything_runs(): void
    {
        Schema::create('jt_base_probe', function ($t) {
            $t->id();
            $t->string('victim')->nullable();
        });
        $this->tables[] = 'jt_base_probe';
        $this->module('Bad', 'jtbad', [], "        Schema::table('jt_base_probe', function (Blueprint \$t) { \$t->dropColumn('victim'); });");
        $plan = $this->installer()->plan('jtbad');

        $this->assertStringContainsString('destructive migration', implode("\n", $plan['errors']));
        $this->expectException(\LogicException::class);
        try {
            $this->installer()->apply($plan);
        } finally {
            $this->assertTrue(Schema::hasColumn('jt_base_probe', 'victim'));
            $this->assertFalse(DB::table('migrations')->where('migration', '2026_10_11_900000_create_jtbad_tables')->exists());
        }
    }

    private function dropVictimBody(): string
    {
        Schema::create('jt_legacy_probe', function ($t) {
            $t->id();
            $t->string('victim')->nullable();
        });
        $this->tables[] = 'jt_legacy_probe';

        return "        Schema::table('jt_legacy_probe', function (Blueprint \$t) { \$t->dropColumn('victim'); });";
    }

    public function test_legacy_migrations_are_honoured_only_for_the_signed_build_of_the_feature(): void
    {
        $extra = ['slots' => ['data' => ['legacy_migrations' => ['2026_10_11_900000_create_jtlegacy_tables']]]];
        $this->module('Legacy', 'jtlegacy', $extra, $this->dropVictimBody());

        // not signed: the list is ignored, the scan runs and refuses the dropColumn
        $unsigned = $this->installer()->plan('jtlegacy');
        $this->assertStringContainsString('destructive migration', implode("\n", $unsigned['errors']));

        // signed (the catalogue holds this folder's exact content): the listed original migration is not scanned again
        $catalogue = (new \App\Features\FirstPartyCatalogue(['jtlegacy' => ['module' => null, 'sha256' => null]]))
            ->with('jtlegacy', 'Legacy', \App\Features\FirstPartyCatalogue::contentHash($this->root . '/Modules/Legacy'));
        $signed = (new FeatureInstaller($this->root . '/Modules', $this->root . '/modules_statuses.json', null, $catalogue))->plan('jtlegacy');
        $this->assertStringNotContainsString('destructive migration', implode("\n", $signed['errors']));
    }

    private function convertUsersColumnBody(): string
    {
        return "        if (Schema::hasColumn('users', 'jt_conv')) {
            DB::statement('ALTER TABLE `users` MODIFY `jt_conv` BIGINT NOT NULL DEFAULT 0');
        }";
    }

    private function signedInstaller(string $dir, string $slug): FeatureInstaller
    {
        $catalogue = (new \App\Features\FirstPartyCatalogue([$slug => ['module' => null, 'sha256' => null]]))
            ->with($slug, $dir, \App\Features\FirstPartyCatalogue::contentHash($this->root . '/Modules/' . $dir));

        return new FeatureInstaller($this->root . '/Modules', $this->root . '/modules_statuses.json', null, $catalogue);
    }

    public function test_a_feature_may_convert_a_users_column_it_owns_on_a_server_that_had_it_as_double(): void
    {
        Schema::table('users', fn ($t) => $t->double('jt_conv')->default(0));
        try {
            $this->module('JtOwner', 'jtowner', ['slots' => ['data' => ['legacy_migrations' => ['2026_10_11_900000_create_jtowner_tables']]]], $this->convertUsersColumnBody());
            file_put_contents($this->root . '/Modules/JtOwner/Database/users-columns.json', json_encode(['columns' => ['jt_conv' => ['owner' => 'jtowner', 'type' => 'bigint']]]));
            $installer = $this->signedInstaller('JtOwner', 'jtowner');

            $plan = $installer->plan('jtowner');
            $this->assertSame([], $plan['errors']);
            $done = $installer->apply($plan);

            $this->assertSame(['jtowner'], $done['installed']);
            $this->assertSame('bigint', strtolower((string) DB::selectOne("SELECT DATA_TYPE AS t FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'jt_conv'")->t));
        } finally {
            Schema::table('users', fn ($t) => $t->dropColumn('jt_conv'));
        }
    }

    public function test_a_feature_cannot_claim_a_base_users_column_to_change_it(): void
    {
        $this->module('JtGrab', 'jtgrab', [], '');
        file_put_contents($this->root . '/Modules/JtGrab/Database/users-columns.json', json_encode(['columns' => ['status' => ['owner' => 'jtgrab'], 'jt_mine' => ['owner' => 'jtgrab']]]));
        $own = new \ReflectionMethod(FeatureInstaller::class, 'isOwnUsersColumn');
        $installer = $this->signedInstaller('JtGrab', 'jtgrab');

        $this->assertFalse($own->invoke($installer, 'jtgrab', '`status` tinyint NOT NULL DEFAULT 1'), 'a column of the base stays under the guard');
        $this->assertTrue($own->invoke($installer, 'jtgrab', '`jt_mine` bigint NOT NULL DEFAULT 0'));
    }

    public function test_a_feature_that_does_not_own_the_users_column_is_still_refused_for_changing_it(): void
    {
        Schema::table('users', fn ($t) => $t->double('jt_conv')->default(0));
        try {
            $this->module('JtOther', 'jtother', ['slots' => ['data' => ['legacy_migrations' => ['2026_10_11_900000_create_jtother_tables']]]], $this->convertUsersColumnBody());
            $installer = $this->signedInstaller('JtOther', 'jtother');
            $plan = $installer->plan('jtother');
            $this->assertSame([], $plan['errors']);

            try {
                $installer->apply($plan);
                $this->fail('the install changed a users column nobody gave it');
            } catch (\App\Features\BaseTableChanged $e) {
                $this->assertStringContainsString('jt_conv', $e->getMessage());
            }
        } finally {
            Schema::table('users', fn ($t) => $t->dropColumn('jt_conv'));
        }
    }

    private function dropSettingsColumnBody(): string
    {
        return "        if (Schema::hasColumn('user_settings', 'jt_gone')) {
            Schema::table('user_settings', function (Blueprint \$t) { \$t->dropColumn('jt_gone'); });
        }";
    }

    public function test_a_feature_may_drop_a_user_settings_column_it_registered(): void
    {
        Schema::table('user_settings', fn ($t) => $t->tinyInteger('jt_gone')->default(1));
        try {
            $this->module('JtSettingsOwner', 'jtsettingsowner', ['slots' => ['data' => ['legacy_migrations' => ['2026_10_11_900000_create_jtsettingsowner_tables']]]], $this->dropSettingsColumnBody());
            file_put_contents($this->root . '/Modules/JtSettingsOwner/Database/user-settings-columns.json', json_encode(['columns' => ['jt_gone' => ['owner' => 'jtsettingsowner', 'type' => 'tinyint', 'default' => '1']]]));
            $installer = $this->signedInstaller('JtSettingsOwner', 'jtsettingsowner');

            $plan = $installer->plan('jtsettingsowner');
            $this->assertSame([], $plan['errors']);
            $installer->apply($plan);

            $this->assertFalse(Schema::hasColumn('user_settings', 'jt_gone'));
        } finally {
            if (Schema::hasColumn('user_settings', 'jt_gone')) {
                Schema::table('user_settings', fn ($t) => $t->dropColumn('jt_gone'));
            }
        }
    }

    public function test_a_feature_cannot_claim_a_base_user_settings_column_to_drop_it(): void
    {
        $base = array_key_first(json_decode((string) file_get_contents(base_path('database/schema/user-settings-columns.json')), true)['columns']);
        $this->module('JtSettingsGrab', 'jtsettingsgrab', [], '');
        file_put_contents($this->root . '/Modules/JtSettingsGrab/Database/user-settings-columns.json', json_encode(['columns' => [$base => ['owner' => 'jtsettingsgrab'], 'jt_mine' => ['owner' => 'jtsettingsgrab']]]));
        $own = new \ReflectionMethod(FeatureInstaller::class, 'isOwnUsersColumn');
        $installer = $this->signedInstaller('JtSettingsGrab', 'jtsettingsgrab');

        $this->assertFalse($own->invoke($installer, 'jtsettingsgrab', "`{$base}` bigint NOT NULL", 'user_settings'), 'a column of the base stays under the guard');
        $this->assertTrue($own->invoke($installer, 'jtsettingsgrab', '`jt_mine` tinyint NOT NULL DEFAULT 1', 'user_settings'));
        $this->assertFalse($own->invoke($installer, 'jtsettingsgrab', '`jt_mine` tinyint NOT NULL DEFAULT 1'), 'the users file is a different file');
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('retiredColumnTables')]
    public function test_a_feature_may_drop_a_column_its_legacy_migration_names_even_after_the_file_forgot_it(string $table): void
    {
        $body = "        if (Schema::hasColumn('{$table}', 'jt_retired')) {
            Schema::table('{$table}', function (Blueprint \$t) { \$t->dropColumn('jt_retired'); });
        }";
        // default 0: the column holds nothing, whatever rows an earlier test left in the table (the drop guard refuses a column that holds data)
        Schema::table($table, fn ($t) => $t->tinyInteger('jt_retired')->default(0));
        try {
            // no Database/*-columns.json line for jt_retired: the release that drops it also took the line out
            $this->module('JtRetire', 'jtretire', ['slots' => ['data' => ['legacy_migrations' => ['2026_10_11_900000_create_jtretire_tables']]]], $body);
            $installer = $this->signedInstaller('JtRetire', 'jtretire');
            $plan = $installer->plan('jtretire');
            $this->assertSame([], $plan['errors']);
            $installer->apply($plan);

            $this->assertFalse(Schema::hasColumn($table, 'jt_retired'));
        } finally {
            if (Schema::hasColumn($table, 'jt_retired')) {
                Schema::table($table, fn ($t) => $t->dropColumn('jt_retired'));
            }
        }
    }

    /** @return array<string,array{string}> */
    public static function retiredColumnTables(): array
    {
        return ['users' => ['users'], 'user_settings' => ['user_settings']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('retiredColumnTables')]
    public function test_a_legacy_migration_cannot_make_a_base_or_another_features_column_its_own(string $table): void
    {
        $file = $table === 'users' ? 'users-columns.json' : 'user-settings-columns.json';
        $base = array_key_first(json_decode((string) file_get_contents(base_path('database/schema/' . $file)), true)['columns']);
        $drop = "        Schema::table('{$table}', function (Blueprint \$t) { \$t->dropColumn(['{$base}', 'jt_theirs', 'jt_mine']); });";
        $this->module('JtDropper', 'jtdropper', ['slots' => ['data' => ['legacy_migrations' => ['2026_10_11_900000_create_jtdropper_tables']]]], $drop);
        $this->module('JtTheirs', 'jttheirs', []);
        file_put_contents($this->root . '/Modules/JtTheirs/Database/' . $file, json_encode(['columns' => ['jt_theirs' => ['owner' => 'jttheirs']]]));
        $own = new \ReflectionMethod(FeatureInstaller::class, 'isOwnUsersColumn');
        $installer = $this->signedInstaller('JtDropper', 'jtdropper');

        $this->assertFalse($own->invoke($installer, 'jtdropper', "`{$base}` bigint NOT NULL", $table), 'a base column cannot be dropped');
        $this->assertFalse($own->invoke($installer, 'jtdropper', '`jt_theirs` tinyint NOT NULL', $table), 'another feature\'s column is not ours to drop');
        $this->assertTrue($own->invoke($installer, 'jtdropper', '`jt_mine` tinyint NOT NULL', $table));
    }

    public function test_an_older_version_than_the_installed_one_is_refused_unless_downgrade_is_allowed(): void
    {
        $this->module('Ver', 'jtver', ['version' => '1.1.0'], $this->createTableBody('jtver'));
        $this->installer()->apply($this->installer()->plan('jtver'));
        $this->assertSame('1.1.0', json_decode((string) file_get_contents($this->root . '/modules_statuses_versions.json'), true)['jtver']);

        $manifest = json_decode((string) file_get_contents($this->root . '/Modules/Ver/feature.json'), true);
        $manifest['version'] = '1.0.0';
        file_put_contents($this->root . '/Modules/Ver/feature.json', json_encode($manifest));

        $refused = $this->installer()->plan('jtver');
        $this->assertStringContainsString('OLDER than the 1.1.0', implode("\n", $refused['errors']));

        $allowed = $this->installer()->plan('jtver', true);
        $this->assertStringNotContainsString('OLDER', implode("\n", $allowed['errors']));
        $this->installer()->apply($allowed);
        $this->assertSame('1.0.0', json_decode((string) file_get_contents($this->root . '/modules_statuses_versions.json'), true)['jtver']);
    }

    public function test_the_signature_check_upgrade_runs_names_a_module_changed_after_signing(): void
    {
        $this->module('Sig', 'jtsig', [], null);
        $catalogue = (new \App\Features\FirstPartyCatalogue(['jtsig' => ['module' => null, 'sha256' => null]]))
            ->with('jtsig', 'Sig', \App\Features\FirstPartyCatalogue::contentHash($this->root . '/Modules/Sig'));
        $installer = new FeatureInstaller($this->root . '/Modules', $this->root . '/modules_statuses.json', null, $catalogue);
        $this->assertNull($installer->signatureProblem('jtsig'));

        file_put_contents($this->root . '/Modules/Sig/Changed.php', "<?php\n// added after signing\n");
        $this->assertStringContainsString('does not match the signed hash', (string) $installer->signatureProblem('jtsig'));
    }

    /** @param 'rename'|'drop'|'add_drop' $mode */
    private function renameBody(string $mode): string
    {
        return match ($mode) {
            'rename' => "        if (Schema::hasColumn('users', 'jt_old') && ! Schema::hasColumn('users', 'jt_new')) {\n            DB::statement('ALTER TABLE `users` RENAME COLUMN `jt_old` TO `jt_new`');\n        }",
            'drop' => "        if (Schema::hasColumn('users', 'jt_old')) {\n            DB::statement('ALTER TABLE `users` DROP COLUMN `jt_old`');\n        }",
            'add_drop' => "        if (! Schema::hasColumn('users', 'jt_new')) {\n            DB::statement('ALTER TABLE `users` ADD COLUMN `jt_new` BIGINT NULL DEFAULT 0');\n        }\n        if (Schema::hasColumn('users', 'jt_old')) {\n            DB::statement('ALTER TABLE `users` DROP COLUMN `jt_old`');\n        }",
        };
    }
    private function renameModule(string $dir, string $slug, string $mode): FeatureInstaller
    {
        $this->module($dir, $slug, ['slots' => ['data' => ['legacy_migrations' => ["2026_10_11_900000_create_{$slug}_tables"]]]], $this->renameBody($mode));
        file_put_contents($this->root . "/Modules/{$dir}/Database/users-columns.json", json_encode(['columns' => ['jt_new' => ['owner' => $slug, 'type' => 'bigint', 'renamed_from' => 'jt_old']]]));

        return $this->signedInstaller($dir, $slug);
    }

    private function meowShapedUser(): int
    {
        DB::statement("ALTER TABLE `users` ADD COLUMN `jt_old` bigint unsigned DEFAULT '0' COMMENT 'رصيد كوين'");
        DB::table('users')->where('id', 987654)->delete();
        DB::table('users')->insert(['id' => 987654, 'name' => 'jt rename', 'jt_old' => 12345]);

        return 987654;
    }

    private function cleanRenameUser(): void
    {
        DB::table('users')->where('id', 987654)->delete();
        foreach (['jt_old', 'jt_new'] as $c) {
            if (Schema::hasColumn('users', $c)) {
                Schema::table('users', fn ($t) => $t->dropColumn($c));
            }
        }
    }

    public function test_a_users_column_the_feature_renames_keeps_its_value_and_the_install_goes_through(): void
    {
        try {
            $id = $this->meowShapedUser();
            $installer = $this->renameModule('JtRen', 'jtren', 'rename');
            $plan = $installer->plan('jtren');
            $this->assertSame([], $plan['errors']);

            $installer->apply($plan);

            $this->assertFalse(Schema::hasColumn('users', 'jt_old'));
            $this->assertSame(12345, (int) DB::table('users')->where('id', $id)->value('jt_new'));
        } finally {
            $this->cleanRenameUser();
        }
    }

    public function test_a_feature_that_declares_a_rename_but_only_drops_the_old_column_is_refused(): void
    {
        try {
            $this->meowShapedUser();
            $installer = $this->renameModule('JtRenDrop', 'jtrendrop', 'drop');

            try {
                $installer->apply($installer->plan('jtrendrop'));
                $this->fail('the old column went and no new one took its place');
            } catch (\App\Features\FeatureInstallRefused $e) {
                // the statement is stopped before it runs: the value is still there
                $this->assertStringContainsString('jt_old', $e->getMessage());
                $this->assertTrue(Schema::hasColumn('users', 'jt_old'));
            }
        } finally {
            $this->cleanRenameUser();
        }
    }

    public function test_the_old_name_is_not_the_features_without_the_declaration_and_never_when_it_is_a_base_column(): void
    {
        $own = new \ReflectionMethod(FeatureInstaller::class, 'isOwnUsersColumn');
        $this->module('JtRenNo', 'jtrenno', [], '');
        file_put_contents($this->root . '/Modules/JtRenNo/Database/users-columns.json', json_encode(['columns' => ['jt_new' => ['owner' => 'jtrenno'], 'status2' => ['owner' => 'jtrenno', 'renamed_from' => 'status']]]));
        $installer = $this->signedInstaller('JtRenNo', 'jtrenno');

        $this->assertFalse($own->invoke($installer, 'jtrenno', '`jt_old` bigint DEFAULT 0'));
        $this->assertFalse($own->invoke($installer, 'jtrenno', '`status` tinyint NOT NULL DEFAULT 1'), 'a base column is never given away by a rename declaration');
    }

    public function test_a_server_that_already_has_the_new_column_and_the_old_one_is_refused_when_the_migration_only_drops_the_old(): void
    {
        try {
            $this->meowShapedUser();
            Schema::table('users', fn ($t) => $t->unsignedBigInteger('jt_new')->nullable()->default(0));
            $installer = $this->renameModule('JtRenBoth', 'jtrenboth', 'drop');

            try {
                $installer->apply($installer->plan('jtrenboth'));
                $this->fail('both columns were there, the old one was dropped, the value went with it');
            } catch (\App\Features\FeatureInstallRefused $e) {
                $this->assertStringContainsString('jt_old', $e->getMessage());
                $this->assertTrue(Schema::hasColumn('users', 'jt_old'));
            }
        } finally {
            $this->cleanRenameUser();
        }
    }

    #[\PHPUnit\Framework\Attributes\Group('needs-features')]
    public function test_a_new_column_added_while_the_old_one_is_dropped_without_the_values_is_refused_with_both_numbers(): void
    {
        try {
            $this->meowShapedUser();
            $installer = $this->renameModule('JtRenAdd', 'jtrenadd', 'add_drop');

            try {
                $installer->apply($installer->plan('jtrenadd'));
                $this->fail('the values of the old column were not carried to the new one');
            } catch (\App\Features\FeatureInstallRefused $e) {
                // the drop of the old column is stopped before it runs, so its value is still there to carry over by hand
                $this->assertStringContainsString('users.jt_old holds data', $e->getMessage());
                $this->assertTrue(Schema::hasColumn('users', 'jt_old'));
            }
        } finally {
            $this->cleanRenameUser();
        }
    }
    /**
     * The drop guard stops a drop of a column with data before it runs, so the base-table net (the numbers, "did not carry the values over")
     * is only reached when the guard is not on the connection: this puts the connection in the state "already hooked, with nothing hooked".
     */
    private function withoutTheDropGuard(callable $run): void
    {
        $conn = \Illuminate\Support\Facades\DB::connection();
        $callbacks = new \ReflectionProperty(\Illuminate\Database\Connection::class, 'beforeExecutingCallbacks');
        $hooked = new \ReflectionProperty(FeatureInstaller::class, 'guardHooked');
        $map = new \WeakMap();
        $map[$conn] = true;
        $saved = $callbacks->getValue($conn);
        $callbacks->setValue($conn, []);
        $hooked->setValue(null, $map);
        try {
            $run();
        } finally {
            $callbacks->setValue($conn, $saved);
            $hooked->setValue(null, null);
        }
    }

    public function test_the_base_table_net_still_reports_the_values_that_were_not_carried_when_the_guard_is_off(): void
    {
        try {
            $this->meowShapedUser();
            $installer = $this->renameModule('JtRenAdd', 'jtrenadd', 'add_drop');

            $this->withoutTheDropGuard(function () use ($installer) {
                try {
                    $installer->apply($installer->plan('jtrenadd'));
                    $this->fail('the values of the old column were not carried to the new one');
                } catch (\App\Features\BaseTableChanged $e) {
                    $this->assertStringContainsString('did not carry the values over', $e->getMessage());
                    // the table may hold rows other tests left: the count is the same before and after, whatever it is
                    $this->assertMatchesRegularExpression('/before: ([1-9]\d*) values, checksum \d+; after: \1 values/', $e->getMessage());
                }
            });
        } finally {
            $this->cleanRenameUser();
        }
    }

    #[\PHPUnit\Framework\Attributes\Group('needs-features')]
    public function test_the_wallet_declares_that_coin_balance_was_coins(): void
    {
        $json = json_decode((string) file_get_contents(base_path('Modules/Wallet/Database/users-columns.json')), true);

        $this->assertSame('coins', $json['columns']['coin_balance']['renamed_from']);
    }

}
