<?php

declare(strict_types=1);

namespace Tests\Feature\Sync;

use App\Console\Commands\SyncingMigrateCommand;
use App\Features\FeatureInstaller;
use App\Features\FirstPartyCatalogue;
use App\Features\OctaneReloader;
use App\Support\Sync\AppSync;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\TestCase;

/**
 * An update that leaves a feature behind because its signature was refused says which feature, why, and what to do, and exits non-zero.
 *
 * An upgrade: `php artisan migrate` ended with exit 1 right after "sync: panel rows of the installed features" and not one word more.
 * Another feature of the same run had a new migration, so feature:upgrade called `migrate --path` inside `migrate`: the same command object, whose
 * output stayed pointed at the inner buffer. The log line had lost the reason too: Artisan::output() answered for that inner migrate.
 */
final class TheRefusedFeatureIsNamedTest extends TestCase
{
    private const MIGRATION = '2026_12_13_000000_create_jtok_rows';

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir() . '/refused-feature-' . bin2hex(random_bytes(5));
        config(['modules.activators.file.statuses-file' => $this->root . '/modules_statuses.json', 'features.modules_path' => $this->root . '/Modules']);
        $this->app->instance(OctaneReloader::class, new class() extends OctaneReloader {
            protected function running(): bool
            {
                return false;
            }
        });

        // jtok is sound and brings a new migration; jtref was changed after it was signed
        foreach (['Jtok' => 'jtok', 'Jtref' => 'jtref'] as $dir => $slug) {
            mkdir("{$this->root}/Modules/{$dir}/Database/Migrations", 0777, true);
            file_put_contents("{$this->root}/Modules/{$dir}/feature.json", json_encode(['slug' => $slug, 'version' => '1.0.0', 'requires' => [], 'slots' => $slug === 'jtok' ? ['data' => ['tables' => ['f_jtok__rows']]] : new \stdClass()]));
            DB::table('app_features')->insert(['name' => $slug, 'slug' => $slug, 'status' => 0, 'created_at' => now(), 'updated_at' => now()]);
        }
        file_put_contents("{$this->root}/Modules/Jtok/Database/Migrations/" . self::MIGRATION . '.php', <<<'PHP'
        <?php
        use Illuminate\Database\Migrations\Migration;
        use Illuminate\Database\Schema\Blueprint;
        use Illuminate\Support\Facades\Schema;
        return new class extends Migration {
            public function up(): void { if (! Schema::hasTable('f_jtok__rows')) { Schema::create('f_jtok__rows', function (Blueprint $t) { $t->id(); }); } }
            public function down(): void { Schema::dropIfExists('f_jtok__rows'); }
        };
        PHP);
        file_put_contents($this->root . '/modules_statuses.json', json_encode(['Jtok' => true, 'Jtref' => true]));
        $catalogue = new FirstPartyCatalogue(['jtok' => ['module' => null, 'sha256' => null], 'jtref' => ['module' => null, 'sha256' => null]]);
        foreach (['jtok' => 'Jtok', 'jtref' => 'Jtref'] as $slug => $dir) {
            $catalogue = $catalogue->with($slug, $dir, FirstPartyCatalogue::contentHash("{$this->root}/Modules/{$dir}"));
        }
        file_put_contents("{$this->root}/Modules/Jtref/changed.php", '<?php // edited on the server');
        $this->app->bind(FeatureInstaller::class, fn () => new FeatureInstaller($this->root . '/Modules', $this->root . '/modules_statuses.json', null, $catalogue));
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('f_jtok__rows');
        DB::table('migrations')->where('migration', self::MIGRATION)->delete();
        DB::table('app_features')->whereIn('slug', ['jtok', 'jtref'])->delete();
        \Illuminate\Support\Facades\File::deleteDirectory($this->root);
        parent::tearDown();
    }

    /** the panel-rows step of AppSync alone, in the real class: the seeders and the translations are not what is tested */
    private function panelRowsStep(callable $say): array
    {
        $sync = new AppSync();
        (new \ReflectionMethod($sync, 'step'))->invoke($sync, 'panel rows of the installed features', $say, (new \ReflectionMethod($sync, 'panelRows'))->getClosure($sync));

        $read = fn (string $p) => (new \ReflectionProperty($sync, $p))->getValue($sync);

        return ['ok' => $read('failed') === [], 'failed' => $read('failed'), 'warnings' => [], 'reasons' => $read('reasons')];
    }

    private function assertNamesTheFeatureTheReasonAndTheWayOut(string $text): void
    {
        $this->assertStringContainsString('the signature of jtref (Modules/Jtref) was refused', $text);
        $this->assertStringContainsString('does not match the signed hash', $text);
        $this->assertStringContainsString('download jtref again from the market', $text);
        $this->assertStringContainsString('php artisan feature:validate jtref', $text);
        $this->assertStringNotContainsString('--sign', $text, 'a server owner cannot sign our release');
    }

    public function test_migrate_names_the_refused_feature_the_reason_and_the_way_out_and_exits_non_zero(): void
    {
        $migrate = new class($this->app->make('migrator'), $this->app->make(Dispatcher::class), fn (callable $say) => $this->panelRowsStep($say)) extends SyncingMigrateCommand {
            public function __construct($migrator, $dispatcher, private \Closure $sync)
            {
                parent::__construct($migrator, $dispatcher);
            }

            protected function shouldSync(): bool
            {
                return empty($this->option('path'));
            }

            protected function migrate(): int
            {
                return empty($this->option('path')) ? self::SUCCESS : parent::migrate();
            }

            protected function runSync(callable $say): array
            {
                return ($this->sync)($say);
            }
        };
        $migrate->setLaravel($this->app);
        // the object artisan holds for `migrate`, so the migrate of feature:upgrade is this same one, as on a server
        $this->app->make(\Illuminate\Contracts\Console\Kernel::class)->registerCommand($migrate);

        $code = $migrate->run(new ArrayInput(['--force' => true]), $out = new BufferedOutput());
        $text = $out->fetch();

        $this->assertTrue(Schema::hasTable('f_jtok__rows'), 'the sound feature was upgraded, through a migrate inside the migrate');
        $this->assertSame(1, $code, $text);
        $this->assertStringContainsString('sync: FAILED panel rows of the installed features', $text);
        $this->assertStringContainsString('migrations ARE applied', $text);
        $this->assertNamesTheFeatureTheReasonAndTheWayOut($text);
        $this->assertStringNotContainsString('jtok', substr($text, (int) strpos($text, 'Not upgraded')), 'the sound feature is not blamed');
    }

    public function test_the_upgrade_command_ends_with_the_names_and_the_reasons(): void
    {
        $code = Artisan::call('feature:upgrade', ['--all' => true, '--apply' => true], $out = new BufferedOutput());
        $text = $out->fetch();

        $this->assertSame(1, $code, $text);
        $this->assertStringContainsString('Not upgraded: jtref.', $text);
        $this->assertNamesTheFeatureTheReasonAndTheWayOut(substr($text, (int) strrpos($text, 'Not upgraded: ')));
    }

    public function test_the_reason_of_a_sync_reaches_its_caller_whole(): void
    {
        $result = $this->panelRowsStep(static function (): void {});

        $this->assertFalse($result['ok']);
        $this->assertCount(1, $result['reasons']);
        $this->assertStringStartsWith('Not upgraded: jtref.', $result['reasons'][0]);
        $this->assertNamesTheFeatureTheReasonAndTheWayOut($result['reasons'][0]);
    }
}
