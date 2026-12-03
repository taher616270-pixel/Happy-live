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
 * A buyer updates with feature:upgrade --all --apply (then appgo:sync). A new version of an installed feature that ships a new
 * migration used to get its panel rows but not its columns: the page answered 500 until someone ran `migrate` by hand.
 * The module lives in a throw-away folder; the tables it creates are dropped in tearDown.
 */
final class FeatureUpgradeRunsNewMigrationsTest extends TestCase
{
    private string $root;

    private const SECOND = '2026_11_06_100000_jtup_second_table';

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir() . '/upgrade-migrations-' . bin2hex(random_bytes(5));
        mkdir($this->root . '/Modules', 0777, true);
        file_put_contents($this->root . '/modules_statuses.json', '{}');
        config(['modules.activators.file.statuses-file' => $this->root . '/modules_statuses.json']);
        $this->app->instance(OctaneReloader::class, new class() extends OctaneReloader {
            protected function running(): bool
            {
                return false;
            }
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('f_jtup__first');
        Schema::dropIfExists('f_jtup__second');
        DB::table('migrations')->whereIn('migration', ['2026_10_11_900000_jtup_first_table', self::SECOND])->delete();
        DB::table('app_features')->where('slug', 'jtup')->delete();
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

    private function migration(string $name, string $table): void
    {
        file_put_contents($this->root . "/Modules/Up/Database/Migrations/{$name}.php", "<?php\n\nuse Illuminate\Database\Migrations\Migration;\nuse Illuminate\Database\Schema\Blueprint;\nuse Illuminate\Support\Facades\Schema;\n\nreturn new class extends Migration {\n    public function up(): void\n    {\n        if (! Schema::hasTable('{$table}')) {\n            Schema::create('{$table}', function (Blueprint \$t) { \$t->id(); \$t->unsignedBigInteger('user_id')->index(); });\n        }\n    }\n\n    public function down(): void\n    {\n        Schema::dropIfExists('{$table}');\n    }\n};\n");
    }

    private function installer(): FeatureInstaller
    {
        $catalogue = (new FirstPartyCatalogue(['jtup' => ['module' => null, 'sha256' => null]]))
            ->with('jtup', 'Up', FirstPartyCatalogue::contentHash($this->root . '/Modules/Up'));

        return new FeatureInstaller($this->root . '/Modules', $this->root . '/modules_statuses.json', null, $catalogue);
    }

    /** an installed feature at 1.0.0 whose folder was then replaced by 1.1.0, which ships one more migration */
    private function installedThenUpdated(): void
    {
        mkdir($this->root . '/Modules/Up/Database/Migrations', 0777, true);
        $manifest = [
            'contract' => '2.1', 'slug' => 'jtup', 'kind' => 'feature', 'version' => '1.0.0',
            'name' => ['key' => 'jtup::feature.name'], 'description' => ['key' => 'jtup::feature.description'],
            'slots' => ['data' => ['tables' => ['f_jtup__first', 'f_jtup__second']]],
        ];
        file_put_contents($this->root . '/Modules/Up/feature.json', json_encode($manifest));
        \Tests\Support\FeatureFixture::complete($this->root . '/Modules/Up');
        $this->migration('2026_10_11_900000_jtup_first_table', 'f_jtup__first');
        $this->installer()->apply($this->installer()->plan('jtup'));
        $this->assertTrue(Schema::hasTable('f_jtup__first'));
        $this->assertFalse(Schema::hasTable('f_jtup__second'));

        $manifest['version'] = '1.1.0';
        file_put_contents($this->root . '/Modules/Up/feature.json', json_encode($manifest));
        $this->migration(self::SECOND, 'f_jtup__second');
        $this->app->bind(FeatureInstaller::class, fn ($app, array $params) => $this->installer());
    }

    public function test_upgrade_apply_runs_the_migration_the_new_version_brought(): void
    {
        $this->installedThenUpdated();

        $exit = Artisan::call('feature:upgrade', ['--all' => true, '--apply' => true], $out = new BufferedOutput());
        $text = $out->fetch();

        $this->assertSame(0, $exit, $text);
        $this->assertTrue(Schema::hasTable('f_jtup__second'), 'the new migration ran with the upgrade');
        $this->assertStringContainsString('jtup  migrates  ' . self::SECOND, $text);
        $this->assertSame(1, DB::table('migrations')->where('migration', self::SECOND)->count());
    }

    public function test_the_dry_run_names_the_migration_and_runs_nothing(): void
    {
        $this->installedThenUpdated();

        $exit = Artisan::call('feature:upgrade', ['--all' => true], $out = new BufferedOutput());
        $text = $out->fetch();

        $this->assertSame(0, $exit, $text);
        $this->assertStringContainsString('jtup  would migrate  ' . self::SECOND, $text);
        $this->assertFalse(Schema::hasTable('f_jtup__second'));
    }

    public function test_a_second_upgrade_has_nothing_left_to_run(): void
    {
        $this->installedThenUpdated();
        Artisan::call('feature:upgrade', ['--all' => true, '--apply' => true]);

        $exit = Artisan::call('feature:upgrade', ['--all' => true, '--apply' => true], $out = new BufferedOutput());
        $text = $out->fetch();

        $this->assertSame(0, $exit, $text);
        $this->assertStringNotContainsString('migrates', $text);
    }
}
