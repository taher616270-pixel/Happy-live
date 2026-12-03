<?php

namespace Tests;

use Database\Seeders\LanguageSeeder;
use Database\Seeders\PermissionTypeSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Support\Facades\DB;

trait CreatesApplication
{
    /**
     * Creates the application.
     *
     * @return \Illuminate\Foundation\Application
     */
    public function createApplication()
    {
        $app = require __DIR__.'/../bootstrap/app.php';

        $this->rememberTheModuleList($app);

        $app->make(Kernel::class)->bootstrap();

        $this->provisionTheDeploySurface($app);

        return $app;
    }

    /**
     * A database built by `migrate` alone is NOT the database the product runs on.
     *
     * Measured on a suite database against
     * production: 263 admin_permissions rows versus 890, and one language row
     * (ur) versus six. Both gaps are DEPLOY artefacts, not migration ones --
     * PermissionTypeSeeder and LanguageSeeder run from DatabaseSeeder and from
     * the deploy on every deploy, so a slug or a language they
     * declare needs no migration of its own and a `migrate`-only database
     * simply does not have it.
     *
     * Twenty-seven red tests came out of that one difference, and none of them
     * were about the code they named:
     *
     *   - 18 "fixture needs permission" failures: the shared admin fixture does
     *     `continue` on every slug it cannot find, so the role it builds ends up
     *     with ZERO permissions and the test measures a 403 it never asked for.
     *   - 3 entity-decision slugs, 1 feature takedown test.
     *   - the position payout-gate tests x2: the zero-permission role moves no money, so
     *     the balance assertion reads `0 !== 50` and looks like a balance bug.
     *   - 3 language failures: with only `ur` seeded, the app answers in Urdu --
     *     MoneyPathMessages matches Urdu text against /user/i, a request view
     *     finds <html lang="ur">, NavbarTicks cannot find `ar` at all.
     *
     * Proven causally before this was written: copying seven missing slugs into a
     * migrate-only database took TraitShadowingExploitTest 7 -> 0,
     * AdminLoginGateTypeMatrixTest 2 -> 0, a portal request permission test
     * 1 -> 0 and ResourceWriteGuardCanaryTest 5 -> 1.
     *
     * Three things decide the shape of the code below.
     *
     * 1. WHERE. This runs inside createApplication(), which Laravel calls from
     *    refreshApplication() BEFORE setUpTraits(). That is the only window in a
     *    test's life that is outside RefreshDatabase's transaction and after
     *    RefreshDatabase's migrate:fresh -- so the seed can never be rolled back
     *    by a test, and a test that wiped the schema gets it rebuilt on the next
     *    boot rather than poisoning the rest of the chunk.
     *
     * 2. NO TRANSACTION. PermissionTypeSeeder opens with TRUNCATE on
     *    permission_types/role_categories, and TRUNCATE implicitly commits in
     *    MySQL: wrapping the seed in a transaction keeps the truncation and
     *    rolls back the rebuild, leaving the pivot empty and the role screen
     *    blank. Same reasoning, same wording, as
     *    tests/Feature/Admin/AdminPermissionCoverageTest.php.
     *
     * 3. CACHE. PermissionTypeSeeder ends in flushCachedAdminPermissions(), which
     *    calls Cache::increment(), and config/cache.php:23 defaults to redis --
     *    which is not running here (PhpRedisConnector, tcp://127.0.0.1:6379).
     *    Measured: under phpunit.xml the seed does NOT hit redis,
     *    because phpunit.xml:44 sets CACHE_DRIVER=array and the redis override in
     *    AppServiceProvider::register() (app/Providers/AppServiceProvider.php:91)
     *    exempts runningUnitTests(). That safety is two files away from this one
     *    and it is not universal: phpunit.regression.xml:18 and phpunit.events.xml:18
     *    both set CACHE_DRIVER=file, and `php artisan db:seed` outside phpunit
     *    gets the redis default. So the store is pinned to `array` for the
     *    duration of the seed and put back afterwards -- the flush exists to stop
     *    a stale permission set reaching a live panel, there is no live panel
     *    here, and every test that follows gets a brand new application with the
     *    real configuration.
     *
     * The guard is a COUNT, not a static flag, and it is deliberately cheap: two
     * counts per application boot. A flag cannot see a RefreshDatabase
     * migrate:fresh empty the tables underneath it; the counts can, and re-heal.
     */
    private const DEPLOY_SEED_MARKER = 'tests.deploy_surface_seeded';

    private function deploySurfaceFingerprint(): string
    {
        static $fingerprint = null;

        if ($fingerprint !== null) {
            return $fingerprint;
        }

        $root = dirname(__DIR__);
        $parts = [];

        foreach (['PermissionTypeSeeder', 'ResourceWriteGateSeeder', 'LanguageSeeder'] as $seeder) {
            $parts[] = md5_file($root . '/database/seeders/' . $seeder . '.php') ?: '';
        }

        foreach (glob($root . '/Modules/*/module.json') ?: [] as $manifest) {
            $parts[] = basename(dirname($manifest)) . ':' . (md5_file($manifest) ?: '');
        }

        sort($parts);

        return $fingerprint = md5(implode('|', $parts));
    }

    private function provisionTheDeploySurface($app): void
    {
        static $unavailable = false;

        if ($unavailable || ($_SERVER['APPGO_NO_DEPLOY_SEED'] ?? getenv('APPGO_NO_DEPLOY_SEED')) === '1') {
            return;
        }

        try {
            if (DB::connection()->getDriverName() !== 'mysql') {
                $unavailable = true;

                return;
            }

            // PermissionTypeSeeder plants the slugs of whatever is installed; LanguageSeeder the languages of that install.
            // A fixed slug count only fits one install, so the permissions are judged by a marker the
            // seeding itself writes: it holds a fingerprint of the seeders and of the installed modules,
            // lives in the database (a migrate:fresh wipes it with the rows it vouches for) and so the
            // seeding runs once per database, and again when a seeder or the module set changes.
            $fingerprint = $this->deploySurfaceFingerprint();
            $permissionsSeeded = DB::table('settings')->where('key', self::DEPLOY_SEED_MARKER)->value('value') === $fingerprint
                && DB::table('admin_permissions')->exists();

            // AdminMenuRebuildSeeder marks a rebuilt menu with the root "For Developers" section. A RefreshDatabase test's migrate:fresh
            // leaves only the rows the migrations plant (about 62), so the menu tests that follow it read a half menu.
            $menu = DB::table('admin_menu')->where('parent_id', 0)->where('title', 'For Developers')->whereNull('uri')->exists();

            if ($permissionsSeeded && $menu) {
                return;
            }
        } catch (\Throwable $e) {
            // No schema yet (a bare database, or mid migrate:fresh). Say nothing
            // and let the schema guard in tests/bootstrap.php be the one voice
            // that reports it.
            $unavailable = true;

            return;
        }

        $cacheStore = $app['config']->get('cache.default');
        $app['config']->set('cache.default', 'array');
        $app->forgetInstance('cache');
        $app->forgetInstance('cache.store');
        \Illuminate\Support\Facades\Cache::clearResolvedInstances();

        try {
            if (! $permissionsSeeded) {
                $app->make(PermissionTypeSeeder::class)->setContainer($app)->__invoke();
                $app->make(LanguageSeeder::class)->setContainer($app)->__invoke();

                DB::table('settings')->where('key', self::DEPLOY_SEED_MARKER)->delete();
                DB::table('settings')->insert([
                    'key' => self::DEPLOY_SEED_MARKER,
                    'value' => $fingerprint,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            if (! $menu) {
                $app->make(\Database\Seeders\AdminMenuRebuildSeeder::class)->setContainer($app)->__invoke();
            }
        } catch (\Throwable $e) {
            $unavailable = true;

            fwrite(STDERR, PHP_EOL . "  [deploy surface] seeding failed: " . $e->getMessage() . PHP_EOL);
        } finally {
            $app['config']->set('cache.default', $cacheStore);
            $app->forgetInstance('cache');
            $app->forgetInstance('cache.store');
            \Illuminate\Support\Facades\Cache::clearResolvedInstances();
        }
    }

    /**
     * Most of every test in this suite was one directory scan, repeated 224 times.
     *
     * Laravel hands each test a brand new application, so the framework boots
     * once per test -- 1393 times for the Regression gate alone. Measured, that boot cost 1.542s, and 1.11s of it was spent inside
     * Nwidart\Modules\FileRepository::scan(): glob every Modules directory for a module.json,
     * read and json_decode all 33 manifests, build 33 Module objects. The 33
     * module service providers call module_path() 224 times between them while
     * they boot, and FileRepository::all() only consults a cache when
     * modules.cache.enabled is set -- config/modules.php:171 leaves it false.
     * So the same 33 manifests were re-read 224 times to build one application.
     *
     * Turning the package's own cache on for the boot takes it to 0.430s: the
     * scan happens once and the other 223 calls read the answer. The
     * application that comes out is identical -- the same 3472 routes, 30
     * modules, 113 providers, view namespaces, migration paths and config hash,
     * compared line by line across 3698 lines of dumped state.
     *
     * Why this is safe where the vendor default is not: the module set is
     * directories on disk, and nothing can add one to a PHP process that is
     * already running. The key is therefore made unique to this process, so a
     * remembered list can never be read by a later run -- which is the only way
     * a cached module list could ever hide a module that had just been added.
     * The flag is set after LoadConfiguration and before RegisterProviders,
     * which is the one window where the value has been read from the file and
     * no provider has resolved the repository yet.
     *
     * The same waste is on every non-Octane production request. The fix that
     * belongs there is modules.cache.enabled in config/modules.php; this trait
     * only speaks for the test process.
     */
    private function rememberTheModuleList($app): void
    {
        static $key = null;

        $key ??= 'laravel-modules-test-' . getmypid() . '-' . bin2hex(random_bytes(6));

        $app->afterBootstrapping(LoadConfiguration::class, static function ($app) use ($key) {
            $app['config']->set('modules.cache.enabled', true);
            $app['config']->set('modules.cache.key', $key);
        });
    }
}
