<?php

declare(strict_types=1);

namespace Tests\Feature\Sync;

use App\Console\Commands\AppSyncCommand;
use App\Console\Commands\SyncingMigrateCommand;
use App\Features\FeatureActivator;
use App\Features\FeatureRegistry;
use App\Features\FirstPartyCatalogue;
use App\Features\OctaneReloader;
use App\Support\Seeding\EnabledFeatureSeeders;
use App\Support\Sync\AppSync;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Nwidart\Modules\Activators\FileActivator;
use Nwidart\Modules\Contracts\ActivatorInterface;
use Nwidart\Modules\Facades\Module;
use Nwidart\Modules\Laravel\LaravelFileRepository;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\Concerns\UsesAFixtureFeature;
use Tests\TestCase;

/**
 * A server that has had, for a long time, a feature without one it needs: the feature does not load there. An update of everything leaves it as it is, says so with
 * what to do, updates the others and ends with 0, so the update script of that server goes on. jtneeds needs jtgone, which is nowhere; jtfine is sound. Both bring a
 * new migration.
 */
final class AFeatureMissingWhatItNeedsIsSkippedTest extends TestCase
{
    use UsesAFixtureFeature;

    private const SENTENCE = 'Skipped: jtneeds needs jtgone, which is not on this server';

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(OctaneReloader::class, new class() extends OctaneReloader {
            protected function running(): bool
            {
                return false;
            }
        });
        $this->installed('Jtfine', 'jtfine', []);
        $this->installed('Jtneeds', 'jtneeds', ['jtgone@^1']);
    }

    protected function tearDown(): void
    {
        foreach (['jtfine', 'jtneeds'] as $slug) {
            Schema::dropIfExists("f_{$slug}__rows");
            DB::table('migrations')->where('migration', "2026_12_19_000000_create_{$slug}_rows")->delete();
        }
        if (Schema::hasColumn('user_settings', 'jtneeds_flag')) {
            Schema::table('user_settings', fn (Blueprint $t) => $t->dropColumn('jtneeds_flag'));
        }
        parent::tearDown();
    }

    private function installed(string $dir, string $slug, array $requires): void
    {
        $path = $this->fixtureFeature($dir, $slug, on: true, manifest: ['requires' => $requires, 'slots' => ['data' => ['tables' => ["f_{$slug}__rows"]]]]);
        mkdir("{$path}/Database/Migrations", 0777, true);
        file_put_contents("{$path}/Database/Migrations/2026_12_19_000000_create_{$slug}_rows.php", str_replace('SLUG', $slug, <<<'PHP'
        <?php
        use Illuminate\Database\Migrations\Migration;
        use Illuminate\Database\Schema\Blueprint;
        use Illuminate\Support\Facades\Schema;
        return new class extends Migration {
            public function up(): void { if (! Schema::hasTable('f_SLUG__rows')) { Schema::create('f_SLUG__rows', function (Blueprint $t) { $t->id(); }); } }
            public function down(): void { Schema::dropIfExists('f_SLUG__rows'); }
        };
        PHP));
        DB::table('app_features')->insert(['name' => $slug, 'slug' => $slug, 'status' => 0, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** the panel-rows step of AppSync alone, in the real class: the seeders and the translations are not what is tested */
    private function panelRowsStep(callable $say): array
    {
        $sync = new AppSync();
        (new \ReflectionMethod($sync, 'step'))->invoke($sync, 'panel rows of the installed features', $say, (new \ReflectionMethod($sync, 'panelRows'))->getClosure($sync));
        $read = fn (string $p) => property_exists($sync, $p) ? (new \ReflectionProperty($sync, $p))->getValue($sync) : [];

        return ['ok' => $read('failed') === [], 'failed' => $read('failed'), 'warnings' => [], 'reasons' => $read('reasons'), 'skipped' => $read('skipped')];
    }

    private function assertSkippedAndTheOtherUpdated(int $code, string $text): void
    {
        $this->assertSame(0, $code, $text);
        $this->assertSame(1, substr_count($text, self::SENTENCE), $text);
        $this->assertStringContainsString('php artisan feature:install jtgone --apply', $text);
        $this->assertStringContainsString('php artisan appgo:sync', $text);
        $this->assertStringContainsString('"Jtneeds": false in ' . config('modules.activators.file.statuses-file'), $text);
        $this->assertFalse(Schema::hasTable('f_jtneeds__rows'), 'the skipped feature was not touched');
        $this->assertTrue(Schema::hasTable('f_jtfine__rows'), 'the other one was updated');
    }

    public function test_the_upgrade_of_everything_skips_it_with_a_warning_and_ends_with_0(): void
    {
        $code = Artisan::call('feature:upgrade', ['--all' => true, '--apply' => true], $out = new BufferedOutput());

        $this->assertSkippedAndTheOtherUpdated($code, $out->fetch());
    }

    public function test_migrate_ends_with_0_and_the_warning_is_written(): void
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

        $this->assertSkippedAndTheOtherUpdated($code, $out->fetch());
    }

    public function test_the_sync_command_ends_with_0_and_the_warning_is_written(): void
    {
        $sync = new class(fn (callable $say) => $this->panelRowsStep($say)) extends AppSyncCommand {
            public function __construct(private \Closure $sync)
            {
                parent::__construct();
            }

            protected function runSync(callable $say, bool $force): array
            {
                return ($this->sync)($say);
            }
        };
        $sync->setLaravel($this->app);

        $code = $sync->run(new ArrayInput([]), $out = new BufferedOutput());

        $this->assertSkippedAndTheOtherUpdated($code, $out->fetch());
    }

    public function test_another_failure_of_the_same_run_still_fails_it_and_the_skip_is_still_said(): void
    {
        $this->fixtureFeature('Jtold', 'jtold', on: true, manifest: ['requires' => ['jtfine@^9']]);
        DB::table('app_features')->insert(['name' => 'jtold', 'slug' => 'jtold', 'status' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $result = $this->panelRowsStep(static function (): void {});

        $this->assertFalse($result['ok']);
        $this->assertStringStartsWith('Not upgraded: jtold.', $result['reasons'][0]);
        $this->assertStringNotContainsString('jtneeds', $result['reasons'][0], 'a skipped feature is not a failed one');
        $this->assertCount(1, $result['skipped']);
        $this->assertStringStartsWith(self::SENTENCE, $result['skipped'][0]);
    }

    /** @param array<string,class-string> $seeders module folder => the seeder its feature.json names */
    private function withSeeders(array $seeders): void
    {
        foreach ($seeders as $dir => $seeder) {
            $file = "{$this->fixtureRoot}/Modules/{$dir}/feature.json";
            $m = json_decode((string) file_get_contents($file), true);
            $m['slots']['data']['seeders'] = [$seeder];
            file_put_contents($file, json_encode($m));
        }
    }

    /** the real module loader, reading the folders and the switch file of the fixture in the place of Modules/ */
    private function loaderWith(ActivatorInterface $activator): void
    {
        $this->app->instance(ActivatorInterface::class, $activator);
        Module::swap(new LaravelFileRepository($this->app, "{$this->fixtureRoot}/Modules"));
    }

    /** what a new `php artisan` of a server starts with: the loader asks a registry that reads the disk as it is now */
    private function aNewProcess(): void
    {
        $this->loaderWith(new FeatureActivator($this->app, new FeatureRegistry("{$this->fixtureRoot}/Modules", $this->fixtureStatuses, null, [], FirstPartyCatalogue::none())));
    }

    public function test_the_seeders_of_an_update_leave_it_out_too(): void
    {
        $this->withSeeders(['Jtfine' => \Database\Seeders\AdminMenuRebuildSeeder::class, 'Jtneeds' => JtneedsRowsSeeder::class]);
        // the switch file alone, which has both on: what leaves it out is the list, not the loader
        $this->loaderWith(new FileActivator($this->app));

        $this->assertSame([\Database\Seeders\AdminMenuRebuildSeeder::class], EnabledFeatureSeeders::list());
    }

    public function test_the_steps_of_the_warning_bring_back_everything_the_update_left_out(): void
    {
        $this->withSeeders(['Jtneeds' => JtneedsRowsSeeder::class]);
        file_put_contents("{$this->fixtureRoot}/Modules/Jtneeds/Database/user-settings-columns.json", json_encode(['columns' => ['jtneeds_flag' => ['type' => 'tinyint', 'nullable' => false, 'default' => 1]]]));
        // the two steps of appgo:sync a feature is in: the seeders (only the features' own here), then the panel rows
        $this->app->bind(\Database\Seeders\UpdateSyncSeeder::class, fn () => new class extends Seeder {
            public function run(): void
            {
                $this->call(EnabledFeatureSeeders::list());
            }
        });
        $sync = function (): array {
            $this->aNewProcess();
            $this->assertSame(0, Artisan::call('db:seed', ['--class' => \Database\Seeders\UpdateSyncSeeder::class, '--force' => true]));

            return $this->panelRowsStep(static function (): void {});
        };

        $skipped = $sync();
        $this->assertFalse(Module::isEnabled('Jtneeds'), 'it does not load');
        $this->assertTrue($skipped['ok']);
        $this->assertCount(1, $skipped['skipped']);
        $this->assertFalse(Schema::hasTable('f_jtneeds__rows'));
        $this->assertFalse(Schema::hasColumn('user_settings', 'jtneeds_flag'), 'its column is left out too');

        preg_match_all('/`php artisan ([^`]+)`/', $skipped['skipped'][0], $steps);
        $this->assertSame(['feature:install jtgone --apply', 'feature:upgrade jtneeds --apply', 'appgo:sync'], $steps[1], 'the steps, in this order');

        $this->fixtureFeature('Jtgone', 'jtgone');
        $this->aNewProcess();
        $this->assertSame(0, Artisan::call('feature:install', ['feature' => 'jtgone', '--apply' => true, '--force' => true, '--backup-done' => true], $out = new BufferedOutput()), $out->fetch());
        $this->aNewProcess();
        $this->assertTrue(Module::isEnabled('Jtneeds'), 'it loads once what it needs is installed');
        $this->assertSame(0, Artisan::call('feature:upgrade', ['feature' => 'jtneeds', '--apply' => true], $out = new BufferedOutput()), $out->fetch());
        $after = $sync();

        $this->assertSame([true, []], [$after['ok'], $after['skipped']]);
        $this->assertTrue(Schema::hasColumn('user_settings', 'jtneeds_flag'), 'the column');
        $this->assertSame([7], DB::table('f_jtneeds__rows')->pluck('id')->all(), 'the table and what its seeder writes');
    }
}

/** the seeder the new version of jtneeds ships: it fails when its table is not there yet */
class JtneedsRowsSeeder extends Seeder
{
    public function run(): void
    {
        DB::table('f_jtneeds__rows')->insertOrIgnore(['id' => 7]);
    }
}
