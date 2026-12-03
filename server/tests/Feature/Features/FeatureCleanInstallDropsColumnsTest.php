<?php

declare(strict_types=1);

namespace Tests\Feature\Features;

use App\Features\CreateGuard;
use App\Features\FeatureInstallRefused;
use App\Features\FeatureInstaller;
use App\Features\FirstPartyCatalogue;
use App\Features\OctaneReloader;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\FeatureFixture;
use Tests\TestCase;

/**
 * The destructive-migration guard protects data that exists. A clean install of a feature whose newest migrations retire a column
 * (mall, gifts) used to be refused as a whole; it must go through when the columns hold nothing, and still be refused when they do,
 * and an upgrade of an installed feature keeps the full refusal. `jtcd_base` plays a table of the base (it is not the feature's).
 */
final class FeatureCleanInstallDropsColumnsTest extends TestCase
{
    private string $root;

    private const DROP = '2026_11_14_900000_jtcd_drop_the_old_column';

    private const FIRST = '2026_11_14_800000_jtcd_box';

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir() . '/clean-drops-' . bin2hex(random_bytes(5));
        mkdir($this->root . '/features/Cd/Database/Migrations', 0777, true);
        file_put_contents($this->root . '/modules_statuses.json', '{}');
        config(['modules.activators.file.statuses-file' => $this->root . '/modules_statuses.json']);
        $this->app->instance(OctaneReloader::class, new class() extends OctaneReloader {
            protected function running(): bool
            {
                return false;
            }
        });
        Schema::dropIfExists('jtcd_base');
        Schema::dropIfExists('f_jtcd__box');
        Schema::create('f_jtcd__box', function ($t) {
            $t->id();
            $t->string('label')->nullable();
        });
        Schema::dropIfExists('jtcd_other');
        Schema::create('jtcd_other', function ($t) {
            $t->id();
            $t->unsignedBigInteger('keepme')->nullable();
        });
        Schema::create('jtcd_base', function ($t) {
            $t->id();
            $t->string('label')->nullable();
            $t->unsignedBigInteger('old_count')->nullable()->default(0);
            $t->decimal('old_value', 20, 4)->nullable()->default(0);
            $t->string('old_text')->nullable();
        });
        DB::table('migrations')->whereIn('migration', [self::DROP, self::FIRST])->delete();
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('jtcd_base');
        Schema::dropIfExists('jtcd_other');
        Schema::dropIfExists('f_jtcd__box');
        DB::table('migrations')->whereIn('migration', [self::DROP, self::FIRST])->delete();
        DB::table('app_features')->where('slug', 'jtcd')->delete();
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

    private function writeMigration(string $name, string $upBody): void
    {
        file_put_contents(
            $this->root . '/features/Cd/Database/Migrations/' . $name . '.php',
            "<?php\n\nuse Illuminate\\Database\\Migrations\\Migration;\nuse Illuminate\\Database\\Schema\\Blueprint;\nuse Illuminate\\Support\\Facades\\Schema;\n\nreturn new class extends Migration {\n    private const COLUMNS = ['old_count', 'old_value'];\n\n    public function up(): void\n    {\n{$upBody}\n    }\n\n    public function down(): void\n    {\n    }\n};\n"
        );
    }

    /** the template names old_count and old_value in a constant; some tests must have the drop name come only from the statement */
    private function withoutColumnList(): void
    {
        $file = $this->root . '/features/Cd/Database/Migrations/' . self::DROP . '.php';
        file_put_contents($file, str_replace("['old_count', 'old_value']", '[]', (string) file_get_contents($file)));
    }

    private function module(string $version = '1.0.0', array $legacy = []): array
    {
        $manifest = [
            'contract' => '2.1', 'slug' => 'jtcd', 'kind' => 'feature', 'version' => $version,
            'name' => ['key' => 'jtcd::feature.name'], 'description' => ['key' => 'jtcd::feature.description'],
            'slots' => ['data' => ['tables' => ['f_jtcd__box'], 'legacy_migrations' => $legacy]],
        ];
        file_put_contents($this->root . '/features/Cd/feature.json', json_encode($manifest));
        FeatureFixture::complete($this->root . '/features/Cd');

        return $manifest;
    }

    private function dropBody(): string
    {
        return "        Schema::table('jtcd_base', fn (Blueprint \$t) => \$t->dropColumn(self::COLUMNS));";
    }

    private function installer(): FeatureInstaller
    {
        $catalogue = (new FirstPartyCatalogue(['jtcd' => ['module' => null, 'sha256' => null]]))
            ->with('jtcd', 'Cd', FirstPartyCatalogue::contentHash($this->root . '/features/Cd'));

        return new FeatureInstaller($this->root . '/features', $this->root . '/modules_statuses.json', null, $catalogue);
    }

    public function test_a_clean_install_may_drop_columns_that_hold_nothing(): void
    {
        DB::table('jtcd_base')->insert([['label' => 'seed', 'old_count' => 0, 'old_value' => 0], ['label' => 'seed2', 'old_count' => null, 'old_value' => null]]);
        $this->writeMigration(self::DROP, $this->dropBody());
        $this->module();

        $plan = $this->installer()->plan('jtcd');

        $this->assertSame([], $plan['errors']);
        $this->assertSame(['jtcd_base' => ['old_count', 'old_value']], $plan['steps']['jtcd']['cleared_drops']);
    }

    public function test_the_clean_install_really_runs_and_the_columns_are_gone(): void
    {
        DB::table('jtcd_base')->insert(['label' => 'seed', 'old_count' => 0, 'old_value' => 0]);
        $this->writeMigration(self::DROP, $this->dropBody());
        $this->module();

        $this->installer()->apply($this->installer()->plan('jtcd'));

        $this->assertFalse(Schema::hasColumn('jtcd_base', 'old_count'));
        $this->assertFalse(Schema::hasColumn('jtcd_base', 'old_value'));
        $this->assertTrue(Schema::hasColumn('jtcd_base', 'label'), 'only the retired columns left');
    }

    public function test_a_clean_install_is_refused_when_a_column_holds_a_number(): void
    {
        DB::table('jtcd_base')->insert([['label' => 'a', 'old_count' => 0], ['label' => 'b', 'old_count' => 7]]);
        $this->writeMigration(self::DROP, $this->dropBody());
        $this->module();

        $errors = $this->installer()->plan('jtcd')['errors'];

        $this->assertCount(1, $errors);
        $this->assertStringContainsString('holds data: jtcd_base.old_count', $errors[0]);
    }

    public function test_a_decimal_value_other_than_zero_is_data_too(): void
    {
        DB::table('jtcd_base')->insert(['label' => 'a', 'old_value' => '0.5000']);
        $this->writeMigration(self::DROP, $this->dropBody());
        $this->module();

        $this->assertStringContainsString('jtcd_base.old_value', implode('|', $this->installer()->plan('jtcd')['errors']));
    }

    public function test_a_table_that_does_not_exist_yet_has_nothing_to_lose(): void
    {
        Schema::drop('jtcd_base');
        $this->writeMigration(self::DROP, $this->dropBody());
        $this->module();

        $this->assertSame([], $this->installer()->plan('jtcd')['errors']);
    }

    public function test_a_column_drop_that_also_changes_a_column_is_still_refused(): void
    {
        $this->writeMigration(self::DROP, $this->dropBody() . "\n        Schema::table('jtcd_base', fn (Blueprint \$t) => \$t->string('label', 10)->nullable()->change());");
        $this->module();

        $errors = $this->installer()->plan('jtcd')['errors'];

        $this->assertNotSame([], $errors);
        $this->assertStringContainsString('destructive migration', $errors[0]);
    }

    public function test_a_table_written_by_a_variable_cannot_be_read_and_is_refused(): void
    {
        $this->writeMigration(self::DROP, "        \$table = 'jtcd_base';\n        Schema::table(\$table, fn (Blueprint \$t) => \$t->dropColumn('old_count'));");
        $this->module();

        $this->assertNotSame([], $this->installer()->plan('jtcd')['errors']);
    }

    public function test_an_upgrade_of_an_installed_feature_keeps_the_refusal_even_with_empty_columns(): void
    {
        $this->writeMigration(self::FIRST, "        if (! Schema::hasTable('f_jtcd__box')) {\n            Schema::create('f_jtcd__box', fn (Blueprint \$t) => \$t->id());\n        }");
        $this->module();
        $this->installer()->apply($this->installer()->plan('jtcd'));
        $this->assertTrue(Schema::hasColumn('jtcd_base', 'old_count'));

        $manifest = $this->module('1.1.0');
        $this->writeMigration(self::DROP, $this->dropBody());
        $manifest = $this->module('1.1.0');

        try {
            $this->installer()->migrateInstalled('jtcd', $manifest, false);
            $this->fail('the upgrade of an installed feature must refuse a column drop');
        } catch (FeatureInstallRefused $e) {
            $this->assertStringContainsString('destructive migration', $e->getMessage());
        }
    }

    public function test_a_column_name_built_in_the_drop_call_is_refused_at_the_plan(): void
    {
        DB::table('jtcd_base')->insert(['label' => 'a', 'old_count' => 7]);
        $this->writeMigration(self::DROP, "        \$p = 'count';\n        Schema::table('jtcd_base', fn (Blueprint \$t) => \$t->dropColumn('old_' . \$p));");
        $this->withoutColumnList();
        $this->module();

        $this->assertNotSame([], $this->installer()->plan('jtcd')['errors']);
    }

    public function test_a_column_name_built_before_the_drop_is_stopped_by_the_statement_before_it_runs(): void
    {
        DB::table('jtcd_base')->insert(['label' => 'a', 'old_count' => 7]);
        $this->writeMigration(self::DROP, "        \$p = 'count';\n        \$cols = ['old_' . \$p];\n        Schema::table('jtcd_base', fn (Blueprint \$t) => \$t->dropColumn(\$cols));");
        $this->withoutColumnList();
        $this->module();
        $plan = $this->installer()->plan('jtcd');
        $this->assertSame([], $plan['errors'], 'the text cannot tell: the statement is the guard');

        try {
            $this->installer()->apply($plan);
            $this->fail('a column holding 7 must not be dropped');
        } catch (FeatureInstallRefused $e) {
            $this->assertStringContainsString('jtcd_base.old_count holds data', $e->getMessage());
        }
        $this->assertTrue(Schema::hasColumn('jtcd_base', 'old_count'));
        $this->assertSame(7, (int) DB::table('jtcd_base')->value('old_count'));
    }

    public function test_a_text_column_holding_a_zero_character_is_data(): void
    {
        foreach (['0', '00', '.'] as $text) {
            DB::table('jtcd_base')->truncate();
            DB::table('jtcd_base')->insert(['label' => 'a', 'old_text' => $text]);
            $this->writeMigration(self::DROP, "        Schema::table('jtcd_base', fn (Blueprint \$t) => \$t->dropColumn('old_text'));");
            $this->module();

            $this->assertStringContainsString('jtcd_base.old_text', implode('|', $this->installer()->plan('jtcd')['errors']), "'{$text}'");
        }
        DB::table('jtcd_base')->truncate();
        DB::table('jtcd_base')->insert([['label' => 'a', 'old_text' => null], ['label' => 'b', 'old_text' => '']]);
        $this->assertSame([], $this->installer()->plan('jtcd')['errors'], 'null and the empty string are nothing');
    }

    public function test_another_connection_is_refused(): void
    {
        $this->writeMigration(self::DROP, "        Schema::table('jtcd_base', fn (Blueprint \$t) => \$t->dropColumn('old_text'));\n        Schema::connection('mysql')->table('jtcd_base', fn (Blueprint \$t) => \$t->dropColumn('old_value'));");
        $this->withoutColumnList();
        $this->module();

        $this->assertNotSame([], $this->installer()->plan('jtcd')['errors']);
    }

    public function test_an_unsigned_module_keeps_the_refusal(): void
    {
        $this->writeMigration(self::DROP, $this->dropBody());
        $this->module();
        $unsigned = new FeatureInstaller($this->root . '/features', $this->root . '/modules_statuses.json', null, new FirstPartyCatalogue(['jtcd' => ['module' => null, 'sha256' => null]]));

        $this->assertStringContainsString('destructive migration', implode('|', $unsigned->plan('jtcd')['errors']));
    }

    public function test_a_drop_on_a_table_outside_the_plan_is_refused_before_anything_goes(): void
    {
        DB::table('jtcd_other')->insert(['keepme' => 7]);
        $this->writeMigration(self::DROP, "        Schema::table('jtcd_base', fn (Blueprint \$t) => \$t->dropColumn('old_text'));\n        Schema::dropColumns('jtcd_other', ['keepme']);");
        $this->withoutColumnList();
        $this->module();

        $this->assertNotSame([], $this->installer()->plan('jtcd')['errors']);
        $this->assertTrue(Schema::hasColumn('jtcd_other', 'keepme'));
    }

    public function test_a_drop_on_another_table_that_the_text_does_not_show_is_stopped_by_the_statement(): void
    {
        DB::table('jtcd_other')->insert(['keepme' => 7]);
        $this->writeMigration(self::DROP, "        Schema::table('jtcd_base', fn (Blueprint \$t) => \$t->dropColumn('old_text'));\n        Schema::getConnection()->getSchemaBuilder()->dropColumns('jtcd_other', ['keepme']);");
        $this->withoutColumnList();
        $this->module();
        $plan = $this->installer()->plan('jtcd');
        $this->assertSame([], $plan['errors'], 'the text does not show it: the statement is the guard');

        try {
            $this->installer()->apply($plan);
            $this->fail('keepme holds 7 and must not be dropped');
        } catch (FeatureInstallRefused $e) {
            $this->assertStringContainsString('jtcd_other.keepme holds data', $e->getMessage());
        }
        $this->assertTrue(Schema::hasColumn('jtcd_other', 'keepme'));
        $this->assertSame(7, (int) DB::table('jtcd_other')->value('keepme'));
    }
    public function test_a_drop_through_another_connection_is_refused_at_the_plan_when_the_text_shows_it(): void
    {
        $this->writeMigration(self::DROP, "        Schema::table('jtcd_base', fn (Blueprint \$t) => \$t->dropColumn('old_text'));\n        \Illuminate\Support\Facades\DB::connection('jtcd_alt')->getSchemaBuilder()->dropColumns('jtcd_other', ['keepme']);");
        $this->withoutColumnList();
        $this->module();

        $this->assertNotSame([], $this->installer()->plan('jtcd')['errors']);
    }

    public function test_a_drop_through_another_connection_the_text_does_not_show_is_stopped_by_its_statement(): void
    {
        config(['database.connections.jtcd_alt' => config('database.connections.' . config('database.default'))]);
        DB::connection('jtcd_alt')->table('jtcd_other')->insert(['keepme' => 7]);
        DB::purge('jtcd_alt'); // the migration opens it again: only the new-connection event can hook it
        $this->writeMigration(self::DROP, "        \$m = 'conn' . 'ection';\n        Schema::table('jtcd_base', fn (Blueprint \$t) => \$t->dropColumn('old_text'));\n        \Illuminate\Support\Facades\DB::\$m('jtcd_alt')->getSchemaBuilder()->dropColumns('jtcd_other', ['keepme']);");
        $this->withoutColumnList();
        $this->module();
        $plan = $this->installer()->plan('jtcd');
        $this->assertSame([], $plan['errors'], 'the text does not show it: the statement is the guard');

        try {
            $this->installer()->apply($plan);
            $this->fail('keepme holds 7 and must not be dropped through another connection');
        } catch (FeatureInstallRefused $e) {
            $this->assertStringContainsString('jtcd_other.keepme holds data', $e->getMessage());
        } finally {
            DB::purge('jtcd_alt');
        }
        $this->assertTrue(Schema::hasColumn('jtcd_other', 'keepme'));
    }

    public function test_the_guard_is_on_even_when_no_table_of_the_plan_exists(): void
    {
        DB::table('jtcd_other')->insert(['keepme' => 7]);
        $this->writeMigration(self::DROP, "        if (Schema::hasTable('ghost_jtcd')) {\n            Schema::table('ghost_jtcd', fn (Blueprint \$t) => \$t->dropColumn('x'));\n        }\n        Schema::getConnection()->getSchemaBuilder()->dropColumns('jtcd_other', ['keepme']);");
        $this->withoutColumnList();
        $this->module();
        $plan = $this->installer()->plan('jtcd');
        $this->assertSame([], $plan['errors']);
        $this->assertSame([], $plan['steps']['jtcd']['guard_tables'], 'no table of the plan exists: the guard must not depend on it');

        try {
            $this->installer()->apply($plan);
            $this->fail('keepme holds 7');
        } catch (FeatureInstallRefused $e) {
            $this->assertStringContainsString('jtcd_other.keepme holds data', $e->getMessage());
        }
        $this->assertTrue(Schema::hasColumn('jtcd_other', 'keepme'));

        Schema::table('jtcd_other', fn (\Illuminate\Database\Schema\Blueprint $t) => $t->dropColumn('keepme')); // the guard is off again outside the install
        $this->assertFalse(Schema::hasColumn('jtcd_other', 'keepme'));
    }

    public function test_raw_sql_through_the_connection_is_refused_at_the_plan(): void
    {
        foreach (["DB::getPdo()->exec('select 1');", "DB::affectingStatement('select 1');", "DB::connection()->getPdo()->query('select 1');", "\$pdo = DB::getPdo();\n        \$pdo->exec('select 1');"] as $raw) {
            $this->writeMigration(self::DROP, "        Schema::table('jtcd_base', fn (Blueprint \$t) => \$t->dropColumn('old_text'));\n        {$raw}");
            $this->withoutColumnList();
            $this->module();

            $errors = implode('|', $this->installer()->plan('jtcd')['errors']);
            $this->assertStringContainsString('raw SQL', $errors, $raw);
        }
    }

    public function test_quoting_a_value_with_pdo_is_not_raw_sql(): void
    {
        $this->writeMigration(self::DROP, "        \$q = DB::getPdo()->quote('x');\n        Schema::table('jtcd_base', fn (Blueprint \$t) => \$t->dropColumn('old_text'));");
        $this->withoutColumnList();
        $this->module();

        $this->assertStringNotContainsString('raw SQL', implode('|', $this->installer()->plan('jtcd')['errors']));
    }

    public function test_the_hook_reads_a_column_name_written_without_backticks(): void
    {
        DB::table('jtcd_other')->insert(['keepme' => 7]);
        $hook = new \ReflectionMethod(FeatureInstaller::class, 'hookDropGuard');
        $hook->invoke(null);
        $on = new \ReflectionProperty(FeatureInstaller::class, 'guardOn');
        $on->setValue(null, true);
        try {
            DB::statement('alter table jtcd_other drop keepme');
            $this->fail('the unquoted name was not read');
        } catch (FeatureInstallRefused $e) {
            $this->assertStringContainsString('jtcd_other.keepme holds data', $e->getMessage());
        } finally {
            $on->setValue(null, false);
        }
        $this->assertTrue(Schema::hasColumn('jtcd_other', 'keepme'));
    }

    public function test_after_a_successful_install_a_drop_of_a_column_with_data_outside_it_goes_through(): void
    {
        $this->writeMigration(self::DROP, $this->dropBody());
        $this->module();
        $this->installer()->apply($this->installer()->plan('jtcd'));
        $this->assertFalse(Schema::hasColumn('jtcd_base', 'old_count'));

        DB::table('jtcd_other')->insert(['keepme' => 7]);
        Schema::table('jtcd_other', fn (\Illuminate\Database\Schema\Blueprint $t) => $t->dropColumn('keepme'));

        $this->assertFalse(Schema::hasColumn('jtcd_other', 'keepme'), 'the guard belongs to the install migrate only');
    }

    public function test_dropping_an_index_or_a_foreign_key_is_not_read_as_dropping_a_column_named_like_the_keyword(): void
    {
        Schema::dropIfExists('f_jtcd__box');
        Schema::create('f_jtcd__box', function ($t) {
            $t->id();
            $t->string('index')->nullable();
            $t->string('label_idx')->nullable()->index('jtcd_label_idx');
        });
        DB::table('f_jtcd__box')->insert(['index' => 'holds data', 'label_idx' => 'x']);
        $legacy = '2026_11_14_700000_jtcd_legacy_index';
        file_put_contents(
            $this->root . '/features/Cd/Database/Migrations/' . $legacy . '.php',
            "<?php\n\nuse Illuminate\Database\Migrations\Migration;\nuse Illuminate\Database\Schema\Blueprint;\nuse Illuminate\Support\Facades\Schema;\n\nreturn new class extends Migration {\n    public function up(): void\n    {\n        Schema::table('f_jtcd__box', fn (Blueprint \$t) => \$t->dropIndex('jtcd_label_idx'));\n    }\n\n    public function down(): void\n    {\n    }\n};\n"
        );
        $this->module('1.0.0', [$legacy]);

        $this->installer()->apply($this->installer()->plan('jtcd'));

        $this->assertSame('holds data', DB::table('f_jtcd__box')->value('index'), 'the column named like the keyword is untouched and the install went through');
        $this->assertSame([], array_filter(DB::select("show index from f_jtcd__box"), fn ($i) => $i->Key_name === 'jtcd_label_idx'));
        DB::table('migrations')->where('migration', $legacy)->delete();
    }

    public function test_a_clean_install_may_rename_a_column_that_holds_data_and_keeps_the_values(): void
    {
        Schema::dropIfExists('f_jtcd__box');
        Schema::create('f_jtcd__box', function ($t) {
            $t->id();
            $t->string('title_ar')->nullable();
        });
        DB::table('f_jtcd__box')->insert(['title_ar' => 'hello']);
        $this->writeMigration(self::DROP, "        Schema::table('f_jtcd__box', fn (Blueprint \$t) => \$t->renameColumn('title_ar', 'title'));");
        $this->withoutColumnList();
        $this->module();

        $plan = $this->installer()->plan('jtcd');
        $this->assertSame([], $plan['errors']);
        $this->installer()->apply($plan);

        $this->assertFalse(Schema::hasColumn('f_jtcd__box', 'title_ar'));
        $this->assertSame('hello', DB::table('f_jtcd__box')->value('title'));
    }

    public function test_rename_then_drop_in_one_migration_passes_when_the_dropped_column_is_empty_and_is_refused_when_it_holds_data(): void
    {
        $body = "        Schema::table('f_jtcd__box', function (Blueprint \$t) {\n            \$t->renameColumn('label', 'label2');\n        });\n        Schema::table('jtcd_base', fn (Blueprint \$t) => \$t->dropColumn('old_text'));";
        DB::table('jtcd_base')->insert(['label' => null, 'old_text' => null]); // a renamed column that holds data is read as data too (the names are read from the text)
        $this->writeMigration(self::DROP, $body);
        $this->withoutColumnList();
        $this->module();
        $this->assertSame([], $this->installer()->plan('jtcd')['errors']);

        DB::table('jtcd_base')->update(['old_text' => 'data']);
        $this->assertStringContainsString('jtcd_base.old_text', implode('|', $this->installer()->plan('jtcd')['errors']));
    }

    public function test_the_drop_of_a_renamed_migration_is_still_stopped_by_its_statement(): void
    {
        DB::table('jtcd_other')->insert(['keepme' => 7]);
        $this->writeMigration(self::DROP, "        Schema::table('f_jtcd__box', fn (Blueprint \$t) => \$t->renameColumn('label', 'label2'));\n        Schema::getConnection()->getSchemaBuilder()->dropColumns('jtcd_other', ['keepme']);");
        $this->withoutColumnList();
        $this->module();
        $plan = $this->installer()->plan('jtcd');
        $this->assertSame([], $plan['errors']);

        try {
            $this->installer()->apply($plan);
            $this->fail('keepme holds 7');
        } catch (FeatureInstallRefused $e) {
            $this->assertStringContainsString('jtcd_other.keepme holds data', $e->getMessage());
        }
        $this->assertTrue(Schema::hasColumn('jtcd_other', 'keepme'));
    }

    public function test_a_rename_beside_a_change_or_a_table_rename_is_still_refused(): void
    {
        foreach ([
            "        Schema::table('f_jtcd__box', fn (Blueprint \$t) => \$t->renameColumn('label', 'label2'));\n        Schema::table('jtcd_base', fn (Blueprint \$t) => \$t->string('old_text', 10)->nullable()->change());",
            "        Schema::table('f_jtcd__box', fn (Blueprint \$t) => \$t->renameColumn('label', 'label2'));\n        Schema::rename('jtcd_other', 'jtcd_other2');",
        ] as $body) {
            $this->writeMigration(self::DROP, $body);
            $this->withoutColumnList();
            $this->module();

            $this->assertStringContainsString('destructive migration', implode('|', $this->installer()->plan('jtcd')['errors']));
        }
    }

    public function test_a_rename_in_an_unsigned_module_is_refused(): void
    {
        $this->writeMigration(self::DROP, "        Schema::table('f_jtcd__box', fn (Blueprint \$t) => \$t->renameColumn('label', 'label2'));");
        $this->withoutColumnList();
        $this->module();
        $unsigned = new FeatureInstaller($this->root . '/features', $this->root . '/modules_statuses.json', null, new FirstPartyCatalogue(['jtcd' => ['module' => null, 'sha256' => null]]));

        $this->assertStringContainsString('destructive migration', implode('|', $unsigned->plan('jtcd')['errors']));
    }

    public function test_an_upgrade_of_an_installed_feature_keeps_refusing_a_rename(): void
    {
        $this->writeMigration(self::FIRST, "        if (! Schema::hasTable('f_jtcd__box')) {\n            Schema::create('f_jtcd__box', fn (Blueprint \$t) => \$t->id());\n        }");
        $this->module();
        $this->installer()->apply($this->installer()->plan('jtcd'));

        $manifest = $this->module('1.1.0');
        $this->writeMigration(self::DROP, "        Schema::table('f_jtcd__box', fn (Blueprint \$t) => \$t->renameColumn('label', 'label2'));");
        $this->withoutColumnList();
        $manifest = $this->module('1.1.0');

        $this->expectException(FeatureInstallRefused::class);
        $this->installer()->migrateInstalled('jtcd', $manifest, false);
    }

    public function test_a_rename_on_a_table_of_the_base_is_refused_at_the_plan_before_anything_runs(): void
    {
        DB::table('jtcd_base')->insert(['label' => 'keep']);
        $this->writeMigration(self::DROP, "        Schema::table('jtcd_base', fn (Blueprint \$t) => \$t->renameColumn('label', 'label2'));");
        $this->withoutColumnList();
        $this->module();

        $errors = implode('|', $this->installer()->plan('jtcd')['errors']);

        $this->assertStringContainsString("not the feature's own", $errors);
        $this->assertTrue(Schema::hasColumn('jtcd_base', 'label'), 'nothing ran');
    }

    public function test_a_rename_on_a_table_read_from_a_variable_is_refused(): void
    {
        $this->writeMigration(self::DROP, "        \$table = 'f_jtcd__box';\n        Schema::table(\$table, fn (Blueprint \$t) => \$t->renameColumn('label', 'label2'));");
        $this->withoutColumnList();
        $this->module();

        $this->assertNotSame([], $this->installer()->plan('jtcd')['errors']);
    }
    public function test_a_rename_on_a_table_the_feature_creates_or_names_with_its_prefix_is_its_own(): void
    {
        $this->writeMigration(self::FIRST, "        if (! Schema::hasTable('jtcd_made')) {\n            Schema::create('jtcd_made', fn (Blueprint \$t) => \$t->id());\n        }");
        foreach (['jtcd_made', 'f_jtcd__other'] as $table) {
            $this->writeMigration(self::DROP, "        Schema::table('{$table}', fn (Blueprint \$t) => \$t->renameColumn('label', 'label2'));");
            $this->withoutColumnList();
            $this->module();

            $this->assertStringNotContainsString('destructive migration', implode('|', $this->installer()->plan('jtcd')['errors']), $table);
            if ($table === 'jtcd_made') {
                unlink($this->root . '/features/Cd/Database/Migrations/' . self::FIRST . '.php');
            }
        }
    }

    public function test_a_table_name_kept_in_a_constant_is_read_by_the_create_guard(): void
    {
        $guarded = "<?php\nreturn new class {\n    private const TABLE = 'f_x__t';\n    public function up(): void\n    {\n        if (! Schema::hasTable(self::TABLE)) {\n            Schema::create(self::TABLE, function () {});\n        }\n    }\n};";
        $bare = str_replace("if (! Schema::hasTable(self::TABLE)) {\n            Schema::create(self::TABLE, function () {});\n        }", 'Schema::create(self::TABLE, function () {});', $guarded);

        $this->assertSame([], CreateGuard::unguarded($guarded));
        $this->assertSame(['f_x__t'], CreateGuard::unguarded($bare));
    }
}
