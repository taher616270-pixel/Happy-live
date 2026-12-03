<?php

declare(strict_types=1);

namespace Tests\Feature\Features;

use App\Features\BaseTableChanged;
use App\Features\FeatureInstaller;
use App\Features\FirstPartyCatalogue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * A Meow server still holds structure that a feature's own migrations created and a later migration of the same feature drops (the dead tables of the
 * medals, the games, the reels; the legacy countries.area_manager_id of the positions). The install guard must read that as the feature's own change,
 * and only that: a table or column it never created, and a build that is not the signed first-party one, stay refused.
 */
final class FeatureInstallerOwnedStructureTest extends TestCase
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
        $this->root = sys_get_temp_dir() . '/feature-owned-' . bin2hex(random_bytes(5));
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

    private function module(string $dir, string $slug, array $extra, string $body): void
    {
        mkdir($this->root . "/Modules/{$dir}/Database/Migrations", 0777, true);
        $name = '2026_10_11_900000_create_' . $slug . '_tables';
        $manifest = array_merge_recursive([
            'contract' => '2.1', 'slug' => $slug, 'kind' => 'feature', 'version' => '1.0.0',
            'name' => ['key' => "{$slug}::feature.name"], 'description' => ['key' => "{$slug}::feature.description"],
            'slots' => ['data' => ['legacy_migrations' => [$name]]],
        ], $extra);
        file_put_contents($this->root . "/Modules/{$dir}/feature.json", json_encode($manifest));
        \Tests\Support\FeatureFixture::complete($this->root . "/Modules/{$dir}");
        $this->switches[] = $slug;
        $this->migrationNames[] = $name;
        file_put_contents($this->root . "/Modules/{$dir}/Database/Migrations/{$name}.php", "<?php\n\nuse Illuminate\\Database\\Migrations\\Migration;\nuse Illuminate\\Database\\Schema\\Blueprint;\nuse Illuminate\\Support\\Facades\\DB;\nuse Illuminate\\Support\\Facades\\Schema;\n\nreturn new class extends Migration {\n    public function up(): void\n    {\n{$body}\n    }\n\n    public function down(): void\n    {\n    }\n};\n");
    }

    private function signed(string $dir, string $slug): FeatureInstaller
    {
        $catalogue = (new FirstPartyCatalogue([$slug => ['module' => null, 'sha256' => null]]))
            ->with($slug, $dir, FirstPartyCatalogue::contentHash($this->root . '/Modules/' . $dir));

        return new FeatureInstaller($this->root . '/Modules', $this->root . '/modules_statuses.json', null, $catalogue);
    }

    private function install(FeatureInstaller $installer, string $slug): void
    {
        $plan = $installer->plan($slug);
        $this->assertSame([], $plan['errors']);
        $installer->apply($plan);
    }

    public function test_a_table_the_features_own_migration_creates_and_drops_is_the_features_on_a_database_that_already_had_it(): void
    {
        // a Meow-like server: the old table is there, created by this feature's own old migration; the manifest no longer lists it
        Schema::create('jt_owned_old', fn ($t) => $t->id());
        $this->tables[] = 'jt_owned_old';
        $this->module('JtOwnedTbl', 'jtownedtbl', ['slots' => ['data' => ['grandfathered' => ['jt_owned_old']]]], "        if (! Schema::hasTable('jt_owned_old')) {\n            Schema::create('jt_owned_old', function (Blueprint \$t) { \$t->id(); });\n        }\n        Schema::dropIfExists('jt_owned_old');");

        $this->install($this->signed('JtOwnedTbl', 'jtownedtbl'), 'jtownedtbl');

        $this->assertFalse(Schema::hasTable('jt_owned_old'));
    }

    public function test_a_table_the_feature_never_created_is_still_caught_when_its_migration_drops_it(): void
    {
        Schema::create('jt_not_mine', fn ($t) => $t->id());
        $this->tables[] = 'jt_not_mine';
        $this->module('JtGrabTbl', 'jtgrabtbl', [], "        Schema::dropIfExists('jt_not_mine');");
        $installer = $this->signed('JtGrabTbl', 'jtgrabtbl');

        // the drop hook lets a clean install drop an EMPTY table, so the net under it is reached with the hook off (what the guard test of FeatureInstallerTest does)
        $this->withoutTheDropGuard(function () use ($installer) {
            try {
                $installer->apply($installer->plan('jtgrabtbl'));
                $this->fail('a feature dropped a table it never created');
            } catch (BaseTableChanged $e) {
                $this->assertStringContainsString('jt_not_mine disappeared', $e->getMessage());
            }
        });
    }

    public function test_the_drop_guard_refuses_a_table_the_feature_never_created_when_it_holds_rows(): void
    {
        Schema::create('jt_not_mine', fn ($t) => $t->id());
        $this->tables[] = 'jt_not_mine';
        DB::table('jt_not_mine')->insert(['id' => 1]);
        $this->module('JtGrabTbl', 'jtgrabtbl', [], "        Schema::dropIfExists('jt_not_mine');");
        $installer = $this->signed('JtGrabTbl', 'jtgrabtbl');

        try {
            $installer->apply($installer->plan('jtgrabtbl'));
            $this->fail('a feature dropped a table that holds rows');
        } catch (\Throwable $e) {
            $this->assertStringContainsString('holds rows', $e->getMessage());
        }
        $this->assertTrue(Schema::hasTable('jt_not_mine'), 'nothing was dropped');
    }

    private function withoutTheDropGuard(callable $run): void
    {
        $conn = DB::connection();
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

    public function test_a_build_that_is_not_the_signed_first_party_one_owns_no_table_by_creating_it(): void
    {
        $this->module('JtThird', 'jtthird', [], "        if (! Schema::hasTable('jt_third_t')) {\n            Schema::create('jt_third_t', function (Blueprint \$t) { \$t->id(); });\n        }");
        $created = new \ReflectionMethod(FeatureInstaller::class, 'createdByOwnMigrations');
        $unsigned = new FeatureInstaller($this->root . '/Modules', $this->root . '/modules_statuses.json', null, new FirstPartyCatalogue([]));

        $this->assertSame([], $created->invoke($unsigned, 'jtthird'));
        $this->assertSame(['jt_third_t'], $created->invoke($this->signed('JtThird', 'jtthird'), 'jtthird'));
    }

    public function test_a_table_of_the_baseline_schema_is_never_the_features_even_when_its_migration_creates_it_by_name(): void
    {
        $this->module('JtBaseName', 'jtbasename', [], "        if (! Schema::hasTable('account_deletion_requests')) {\n            Schema::create('account_deletion_requests', function (Blueprint \$t) { \$t->id(); });\n        }\n        if (! Schema::hasTable('jt_mine_t')) {\n            Schema::create('jt_mine_t', function (Blueprint \$t) { \$t->id(); });\n        }");
        $created = new \ReflectionMethod(FeatureInstaller::class, 'createdByOwnMigrations');

        $this->assertSame(['jt_mine_t'], $created->invoke($this->signed('JtBaseName', 'jtbasename'), 'jtbasename'));
    }

    private function hostWithRetiredColumn(): void
    {
        Schema::create('jt_host', function ($t) {
            $t->id();
            $t->unsignedBigInteger('jt_legacy')->nullable()->index();
            $t->unsignedBigInteger('jt_keep')->nullable()->index();
        });
        $this->tables[] = 'jt_host';
    }

    /** the migration of a feature that (when $adds) put a column on the host table itself, and takes $column away */
    private function dropBody(string $column, bool $adds = true): string
    {
        $add = $adds ? "        if (! Schema::hasColumn('jt_host', '{$column}')) {\n            Schema::table('jt_host', function (Blueprint \$t) { \$t->unsignedBigInteger('{$column}')->nullable(); });\n        }\n" : '';

        return $add . "        Schema::table('jt_host', function (Blueprint \$t) {\n            \$t->dropIndex(['{$column}']);\n            \$t->dropColumn('{$column}');\n        });";
    }

    public function test_a_column_the_feature_declares_retired_may_leave_a_table_with_its_key(): void
    {
        $this->hostWithRetiredColumn();
        $this->module('JtRetire', 'jtretire', ['slots' => ['data' => ['alters' => [['table' => 'jt_host', 'kind' => 'retired_column', 'column' => 'jt_legacy', 'reason' => 'the feature added it and drops it']]]]], $this->dropBody('jt_legacy'));

        $this->install($this->signed('JtRetire', 'jtretire'), 'jtretire');

        $this->assertFalse(Schema::hasColumn('jt_host', 'jt_legacy'));
        $this->assertTrue(Schema::hasColumn('jt_host', 'jt_keep'));
    }

    public function test_a_column_that_is_not_declared_retired_is_still_refused_even_beside_a_declared_one(): void
    {
        $this->hostWithRetiredColumn();
        $this->module('JtRetireOther', 'jtretireother', ['slots' => ['data' => ['alters' => [['table' => 'jt_host', 'kind' => 'retired_column', 'column' => 'jt_legacy', 'reason' => 'declared']]]]], $this->dropBody('jt_keep'));
        $installer = $this->signed('JtRetireOther', 'jtretireother');

        try {
            $installer->apply($installer->plan('jtretireother'));
            $this->fail('a column nobody declared left a base table');
        } catch (BaseTableChanged $e) {
            $this->assertStringContainsString('jt_keep', $e->getMessage());
        }
    }

    public function test_a_retired_column_declaration_is_ignored_for_an_unsigned_build_and_for_a_column_of_the_baseline(): void
    {
        $retired = new \ReflectionMethod(FeatureInstaller::class, 'retiredColumns');
        $manifest = ['slots' => ['data' => ['alters' => [
            ['table' => 'users', 'kind' => 'retired_column', 'column' => 'email', 'reason' => 'x'],
            ['table' => 'jt_host', 'kind' => 'retired_column', 'column' => 'jt_legacy', 'reason' => 'x'],
        ]]]];
        $this->module('JtDecl', 'jtdecl', $manifest, "        Schema::table('jt_host', function (Blueprint \$t) { \$t->unsignedBigInteger('jt_legacy')->nullable(); });");
        $unsigned = new FeatureInstaller($this->root . '/Modules', $this->root . '/modules_statuses.json', null, new FirstPartyCatalogue([]));

        $this->assertSame([], $retired->invoke($unsigned, 'jtdecl', $manifest));
        $this->assertSame(['jt_host' => ['jt_legacy']], $retired->invoke($this->signed('JtDecl', 'jtdecl'), 'jtdecl', $manifest), 'users.email is the base\'s: the declaration for it is dropped');
    }

    public function test_a_declaration_does_not_cover_a_column_the_feature_never_added(): void
    {
        $this->hostWithRetiredColumn();
        // jt_legacy is declared retired, but no migration of this feature ever adds it: it is somebody else's column on a table that is not the baseline's
        $this->module('JtNotAdded', 'jtnotadded', ['slots' => ['data' => ['alters' => [['table' => 'jt_host', 'kind' => 'retired_column', 'column' => 'jt_legacy', 'reason' => 'declared, never added by the feature']]]]], $this->dropBody('jt_legacy', false));
        $installer = $this->signed('JtNotAdded', 'jtnotadded');

        try {
            $installer->apply($installer->plan('jtnotadded'));
            $this->fail('a signed feature dropped a column it did not add');
        } catch (BaseTableChanged $e) {
            $this->assertStringContainsString('jt_legacy', $e->getMessage());
        }
    }

    public function test_a_declared_column_that_is_changed_and_stays_is_refused_not_excused(): void
    {
        $this->hostWithRetiredColumn();
        $body = "        if (! Schema::hasColumn('jt_host', 'jt_legacy')) {\n            Schema::table('jt_host', function (Blueprint \$t) { \$t->unsignedBigInteger('jt_legacy')->nullable(); });\n        }\n        DB::statement('ALTER TABLE `jt_host` MODIFY `jt_legacy` SMALLINT UNSIGNED NULL');";
        $this->module('JtShorten', 'jtshorten', ['slots' => ['data' => ['alters' => [['table' => 'jt_host', 'kind' => 'retired_column', 'column' => 'jt_legacy', 'reason' => 'declared']]]]], $body);
        $installer = $this->signed('JtShorten', 'jtshorten');

        try {
            $installer->apply($installer->plan('jtshorten'));
            $this->fail('a declared column was shortened and the install let it pass');
        } catch (BaseTableChanged $e) {
            $this->assertStringContainsString('jt_legacy', $e->getMessage());
        }
        $this->assertTrue(Schema::hasColumn('jt_host', 'jt_legacy'));
    }

    public function test_a_table_a_raw_create_statement_makes_is_the_features_too_and_a_grandfathered_baseline_table_is_not(): void
    {
        $this->module('JtRaw', 'jtraw', ['slots' => ['data' => ['grandfathered' => ['account_deletion_requests', 'jt_gf_t']]]], "        DB::statement('CREATE TABLE IF NOT EXISTS `jt_raw_t` (id INT)');");
        $created = new \ReflectionMethod(FeatureInstaller::class, 'createdByOwnMigrations');
        $manifest = ['slots' => ['data' => ['grandfathered' => ['account_deletion_requests', 'jt_gf_t']]]];

        $own = $created->invoke($this->signed('JtRaw', 'jtraw'), 'jtraw', $manifest);
        sort($own);

        $this->assertSame(['jt_gf_t', 'jt_raw_t'], $own, 'the raw CREATE TABLE is read; the baseline table named in grandfathered stays the base\'s');
    }

    public function test_the_validator_wants_the_column_of_a_retired_column_entry(): void
    {
        $manifest = ['slots' => ['data' => ['alters' => [['table' => 'jt_host', 'kind' => 'retired_column', 'reason' => 'no column named']]]]];
        $this->module('JtVal', 'jtval', $manifest, '');
        $violations = (new \App\Features\FeatureValidator())->validate(json_decode((string) file_get_contents($this->root . '/Modules/JtVal/feature.json'), true));

        $this->assertStringContainsString('alters_shape', json_encode($violations));
    }
}
