<?php

declare(strict_types=1);

namespace Tests\Feature\Features;

use App\Features\FeatureInstallRefused;
use App\Features\FeatureInstaller;
use App\Features\FirstPartyCatalogue;
use App\Features\OctaneReloader;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\FeatureFixture;
use Tests\TestCase;

/**
 * Same rule as for columns, on a whole table: a clean install of a signed feature may drop a table that is missing or empty, is refused when it
 * holds a row (and the table stays), and an upgrade keeps the full refusal. `jtdt_other` plays a table outside the feature.
 */
final class FeatureCleanInstallDropsTablesTest extends TestCase
{
    private string $root;

    private const DROP = '2026_11_15_900000_jtdt_drop_the_old_table';

    private const FIRST = '2026_11_15_800000_jtdt_first';

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir() . '/clean-drop-tables-' . bin2hex(random_bytes(5));
        mkdir($this->root . '/features/Dt/Database/Migrations', 0777, true);
        file_put_contents($this->root . '/modules_statuses.json', '{}');
        config(['modules.activators.file.statuses-file' => $this->root . '/modules_statuses.json']);
        $this->app->instance(OctaneReloader::class, new class() extends OctaneReloader {
            protected function running(): bool
            {
                return false;
            }
        });
        foreach (['jtdt_other', 'f_jtdt__old'] as $t) {
            Schema::dropIfExists($t);
            Schema::create($t, function ($b) {
                $b->id();
                $b->unsignedBigInteger('n')->nullable();
            });
        }
        DB::table('migrations')->whereIn('migration', [self::DROP, self::FIRST])->delete();
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('jtdt_other');
        Schema::dropIfExists('f_jtdt__old');
        Schema::dropIfExists('f_jtdt__older');
        DB::table('migrations')->whereIn('migration', [self::DROP, self::FIRST])->delete();
        DB::table('app_features')->where('slug', 'jtdt')->delete();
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

    private function writeMigration(string $upBody, string $name = self::DROP): void
    {
        file_put_contents(
            $this->root . '/features/Dt/Database/Migrations/' . $name . '.php',
            "<?php\n\nuse Illuminate\\Database\\Migrations\\Migration;\nuse Illuminate\\Support\\Facades\\Schema;\n\nreturn new class extends Migration {\n    public function up(): void\n    {\n{$upBody}\n    }\n\n    public function down(): void\n    {\n    }\n};\n"
        );
    }

    private function module(string $version = '1.0.0', array $legacy = []): array
    {
        $manifest = [
            'contract' => '2.1', 'slug' => 'jtdt', 'kind' => 'feature', 'version' => $version,
            'name' => ['key' => 'jtdt::feature.name'], 'description' => ['key' => 'jtdt::feature.description'],
            'slots' => ['data' => ['tables' => ['f_jtdt__old'], 'legacy_migrations' => $legacy]],
        ];
        file_put_contents($this->root . '/features/Dt/feature.json', json_encode($manifest));
        FeatureFixture::complete($this->root . '/features/Dt');

        return $manifest;
    }

    private function installer(): FeatureInstaller
    {
        $catalogue = (new FirstPartyCatalogue(['jtdt' => ['module' => null, 'sha256' => null]]))
            ->with('jtdt', 'Dt', FirstPartyCatalogue::contentHash($this->root . '/features/Dt'));

        return new FeatureInstaller($this->root . '/features', $this->root . '/modules_statuses.json', null, $catalogue);
    }

    public function test_a_clean_install_drops_the_features_own_empty_table(): void
    {
        $this->writeMigration("        Schema::dropIfExists('f_jtdt__old');");
        $this->module();

        $plan = $this->installer()->plan('jtdt');
        $this->assertSame([], $plan['errors']);

        $this->installer()->apply($plan);
        $this->assertFalse(Schema::hasTable('f_jtdt__old'));
    }

    private function writeLoopMigration(string $list, string $loopOver = 'self::TABLES'): void
    {
        file_put_contents(
            $this->root . '/features/Dt/Database/Migrations/' . self::DROP . '.php',
            "<?php\n\nuse Illuminate\Database\Migrations\Migration;\nuse Illuminate\Support\Facades\Schema;\n\nreturn new class extends Migration {\n    public const TABLES = {$list};\n\n    public function up(): void\n    {\n        foreach ({$loopOver} as \$table) {\n            if (! Schema::hasTable(\$table)) {\n                continue;\n            }\n            Schema::dropIfExists(\$table);\n        }\n    }\n\n    public function down(): void\n    {\n    }\n};\n"
        );
    }

    public function test_a_loop_over_a_constant_list_of_names_drops_each_empty_table_of_the_list(): void
    {
        $this->writeLoopMigration("['jtdt_other', 'jtdt_missing']");
        $this->module();

        $plan = $this->installer()->plan('jtdt');
        $this->assertSame([], $plan['errors']);
        $this->installer()->apply($plan);

        $this->assertFalse(Schema::hasTable('jtdt_other'));
    }

    public function test_a_loop_over_a_constant_list_refuses_the_table_that_holds_a_row(): void
    {
        DB::table('jtdt_other')->insert(['n' => 1]);
        $this->writeLoopMigration("['jtdt_missing', 'jtdt_other']");
        $this->module();

        $errors = $this->installer()->plan('jtdt')['errors'];

        $this->assertCount(1, $errors);
        $this->assertStringContainsString('holds data: table jtdt_other', $errors[0]);
        $this->assertTrue(Schema::hasTable('jtdt_other'));
    }

    public function test_a_loop_over_a_list_the_text_cannot_read_is_refused(): void
    {
        $this->writeLoopMigration("['jtdt_' . 'other']");
        $this->module();
        $this->assertStringContainsString('destructive migration', implode('|', $this->installer()->plan('jtdt')['errors']));

        $this->writeLoopMigration("['jtdt_other']", 'array_keys(array_flip(self::TABLES))');
        $this->module();
        $this->assertStringContainsString('destructive migration', implode('|', $this->installer()->plan('jtdt')['errors']));
    }

    private function writeUpMigration(string $consts, string $up): void
    {
        file_put_contents(
            $this->root . '/features/Dt/Database/Migrations/' . self::DROP . '.php',
            "<?php\n\nuse Illuminate\\Database\\Migrations\\Migration;\nuse Illuminate\\Support\\Facades\\Schema;\n\nreturn new class extends Migration {\n    {$consts}\n\n    public function up(): void\n    {\n{$up}\n    }\n\n    public function down(): void\n    {\n    }\n};\n"
        );
    }

    public function test_a_loop_with_a_key_and_a_value_drops_each_empty_table_of_the_list(): void
    {
        $this->writeUpMigration("public const TABLES = ['jtdt_other', 'jtdt_missing'];", "        foreach (self::TABLES as \$k => \$table) {\n            Schema::dropIfExists(\$table);\n        }");
        $this->module();

        $plan = $this->installer()->plan('jtdt');
        $this->assertSame([], $plan['errors']);
        $this->installer()->apply($plan);
        $this->assertFalse(Schema::hasTable('jtdt_other'));
    }

    public function test_a_loop_with_a_key_still_refuses_the_table_that_holds_a_row(): void
    {
        DB::table('jtdt_other')->insert(['n' => 1]);
        $this->writeUpMigration("public const TABLES = ['jtdt_other'];", "        foreach (self::TABLES as \$k => \$table) {\n            Schema::dropIfExists(\$table);\n        }");
        $this->module();

        $this->assertStringContainsString('holds data: table jtdt_other', implode('|', $this->installer()->plan('jtdt')['errors']));
    }

    /** @return array<string,array{0:string,1:string}> */
    public static function loopsTheTextCannotReadProvider(): array
    {
        $c = "public const TABLES = ['jtdt_missing']; public const OTHER = ['jtdt_other'];";

        return [
            'the variable is given a value in the loop' => [$c, "        foreach (self::TABLES as \$t) {\n            \$t = 'jtdt_other';\n            Schema::dropIfExists(\$t);\n        }"],
            'the variable grows in the loop' => [$c, "        foreach (self::TABLES as \$t) {\n            \$t .= '_x';\n            Schema::dropIfExists(\$t);\n        }"],
            'two loops use the same variable' => [$c, "        foreach (self::TABLES as \$t) {\n            Schema::dropIfExists(\$t);\n        }\n        foreach (self::OTHER as \$t) {\n            Schema::dropIfExists(\$t);\n        }"],
            'a loop inside a loop uses the same variable' => [$c, "        foreach (self::TABLES as \$t) {\n            foreach (self::OTHER as \$t) {\n                Schema::dropIfExists(\$t);\n            }\n        }"],
            'the drop is after the loop, with the last value' => [$c, "        foreach (self::TABLES as \$t) {\n        }\n        \$t = 'jtdt_other';\n        Schema::dropIfExists(\$t);"],
        ];
    }

    /** @dataProvider loopsTheTextCannotReadProvider */
    public function test_a_loop_whose_variable_is_not_only_the_loop_name_is_refused(string $consts, string $up): void
    {
        DB::table('jtdt_other')->insert(['n' => 1]);
        $this->writeUpMigration($consts, $up);
        $this->module();

        $errors = implode('|', $this->installer()->plan('jtdt')['errors']);
        $this->assertStringContainsString('destructive migration', $errors);
        $this->assertSame(1, DB::table('jtdt_other')->count());
    }

    public function test_a_clean_install_drops_a_table_that_is_not_there(): void
    {
        Schema::drop('jtdt_other');
        $this->writeMigration("        Schema::drop('jtdt_other');\n        Schema::dropIfExists('jtdt_other');");
        $this->module();

        $this->assertSame([], $this->installer()->plan('jtdt')['errors']);
    }

    public function test_a_table_outside_the_feature_that_holds_nothing_goes_without_the_base_net_complaining(): void
    {
        $this->writeMigration("        Schema::dropIfExists('jtdt_other');");
        $this->module();

        $plan = $this->installer()->plan('jtdt');
        $this->assertSame([], $plan['errors']);
        $this->installer()->apply($plan);

        $this->assertFalse(Schema::hasTable('jtdt_other'));
    }

    public function test_a_table_with_a_row_is_refused_at_the_plan_and_stays(): void
    {
        DB::table('jtdt_other')->insert(['n' => 0]);
        $this->writeMigration("        Schema::dropIfExists('jtdt_other');");
        $this->module();

        $errors = $this->installer()->plan('jtdt')['errors'];

        $this->assertCount(1, $errors);
        $this->assertStringContainsString('holds data: table jtdt_other', $errors[0]);
        $this->assertTrue(Schema::hasTable('jtdt_other'));
        $this->assertSame(1, DB::table('jtdt_other')->count());
    }

    public function test_a_table_whose_name_is_built_at_run_time_is_refused(): void
    {
        $this->writeMigration("        \$t = 'jtdt_' . 'other';\n        Schema::dropIfExists(\$t);");
        $this->module();

        $this->assertStringContainsString('destructive migration', implode('|', $this->installer()->plan('jtdt')['errors']));
    }

    public function test_a_table_drop_next_to_a_rename_is_still_refused(): void
    {
        $this->writeMigration("        Schema::dropIfExists('jtdt_other');\n        Schema::rename('f_jtdt__old', 'f_jtdt__older');");
        $this->module();

        $this->assertStringContainsString('destructive migration', implode('|', $this->installer()->plan('jtdt')['errors']));
    }

    public function test_an_unsigned_module_keeps_the_refusal(): void
    {
        $this->writeMigration("        Schema::dropIfExists('jtdt_other');");
        $this->module();
        $unsigned = new FeatureInstaller($this->root . '/features', $this->root . '/modules_statuses.json', null, new FirstPartyCatalogue(['jtdt' => ['module' => null, 'sha256' => null]]));

        $this->assertStringContainsString('destructive migration', implode('|', $unsigned->plan('jtdt')['errors']));
    }

    public function test_an_upgrade_of_an_installed_feature_keeps_the_refusal_even_for_an_empty_table(): void
    {
        $this->writeMigration('        // nothing yet', self::FIRST);
        $this->module();
        $this->installer()->apply($this->installer()->plan('jtdt'));

        $this->writeMigration("        Schema::dropIfExists('jtdt_other');");
        $manifest = $this->module('1.1.0');

        try {
            $this->installer()->migrateInstalled('jtdt', $manifest, false);
            $this->fail('the upgrade of an installed feature must refuse a table drop');
        } catch (FeatureInstallRefused $e) {
            $this->assertStringContainsString('destructive migration', $e->getMessage());
        }
        $this->assertTrue(Schema::hasTable('jtdt_other'));
    }

    public function test_the_statement_stops_a_drop_the_text_does_not_show_when_the_table_holds_a_row(): void
    {
        DB::table('jtdt_other')->insert(['n' => 5]);
        $this->writeMigration("        Schema::dropIfExists('jtdt_other');");
        $this->module('1.0.0', [self::DROP]); // listed legacy: the text is not scanned, the statement is the guard
        $plan = $this->installer()->plan('jtdt');
        $this->assertSame([], $plan['errors']);

        try {
            $this->installer()->apply($plan);
            $this->fail('a table holding a row must not be dropped');
        } catch (FeatureInstallRefused $e) {
            $this->assertStringContainsString('table jtdt_other holds rows', $e->getMessage());
        }
        $this->assertTrue(Schema::hasTable('jtdt_other'));
        $this->assertSame(5, (int) DB::table('jtdt_other')->value('n'));
    }

    public function test_the_statement_lets_an_empty_table_go_and_the_guard_is_off_after_the_install(): void
    {
        $this->writeMigration("        Schema::dropIfExists('jtdt_other');");
        $this->module('1.0.0', [self::DROP]);
        $this->installer()->apply($this->installer()->plan('jtdt'));
        $this->assertFalse(Schema::hasTable('jtdt_other'));

        Schema::create('jtdt_other', fn ($b) => $b->id());
        DB::table('jtdt_other')->insert([[]]);
        Schema::drop('jtdt_other');
        $this->assertFalse(Schema::hasTable('jtdt_other'), 'the guard belongs to the install migrate only');
    }

    public function test_an_installed_feature_that_lists_the_migration_as_legacy_is_not_stopped_by_the_table_guard(): void
    {
        $this->writeMigration('        // nothing yet', self::FIRST);
        $this->module();
        $this->installer()->apply($this->installer()->plan('jtdt'));

        DB::table('f_jtdt__old')->insert(['n' => 3]);
        $this->writeMigration("        Schema::dropIfExists('f_jtdt__old');");
        $this->module('1.1.0', [self::DROP]);
        $plan = $this->installer()->plan('jtdt');
        $this->assertSame([], $plan['errors']);
        $this->assertTrue($plan['steps']['jtdt']['installed']);

        $this->installer()->apply($plan);

        $this->assertFalse(Schema::hasTable('f_jtdt__old'), 'the table guard is for a clean install only');
    }

    public function test_a_table_the_install_itself_made_and_seeded_goes_even_though_it_holds_rows(): void
    {
        Schema::dropIfExists('f_jtdt__old');
        $this->writeMigration(
            "        if (! Schema::hasTable('f_jtdt__old')) {\n            Schema::create('f_jtdt__old', fn (\\Illuminate\\Database\\Schema\\Blueprint \$t) => \$t->id());\n        }\n"
            . "        \\Illuminate\\Support\\Facades\\DB::table('f_jtdt__old')->insert([[], []]);",
            self::FIRST,
        );
        $this->writeMigration("        Schema::dropIfExists('f_jtdt__old');");
        $this->module();
        $plan = $this->installer()->plan('jtdt');
        $this->assertSame([], $plan['errors'], 'the table is not there yet: the plan reads nothing');

        $this->installer()->apply($plan);

        $this->assertFalse(Schema::hasTable('f_jtdt__old'));
    }

    public function test_the_hook_reads_every_table_of_a_multi_table_drop(): void
    {
        DB::table('jtdt_other')->insert(['n' => 5]);
        (new \ReflectionMethod(FeatureInstaller::class, 'hookDropGuard'))->invoke(null);
        $on = new \ReflectionProperty(FeatureInstaller::class, 'guardOn');
        $tables = new \ReflectionProperty(FeatureInstaller::class, 'guardTables');
        $on->setValue(null, true);
        $tables->setValue(null, true);
        (new \ReflectionProperty(FeatureInstaller::class, 'tablesBefore'))->setValue(null, ['jtdt_other' => true, 'f_jtdt__old' => true]);
        try {
            DB::statement('drop table if exists `f_jtdt__old`, jtdt_other');
            $this->fail('the second table of the statement holds a row');
        } catch (FeatureInstallRefused $e) {
            $this->assertStringContainsString('jtdt_other', $e->getMessage());
        } finally {
            $on->setValue(null, false);
            $tables->setValue(null, false);
            (new \ReflectionProperty(FeatureInstaller::class, 'tablesBefore'))->setValue(null, []);
        }
        $this->assertTrue(Schema::hasTable('jtdt_other'));
        $this->assertTrue(Schema::hasTable('f_jtdt__old'));
    }
}
