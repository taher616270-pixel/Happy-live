<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;
    use \Tests\Concerns\LeavesTheDatabaseAsItFoundIt;

    /** @var \WeakMap<\Illuminate\Database\Connection, true>|null */
    private static ?\WeakMap $migrationsTableGuardInstalledOn = null;

    /**
     * A feature's test made no Http::fake() call at all, and the stream client base URL defaults to the real
     * production engine (the engine config base_url) when no env override
     * is set — a REAL response was seen coming back from
     * the real production endpoint during a test run. A test suite must never be
     * able to reach a real, possibly-production endpoint by omission.
     */
    /** the environment the application booted with: a test that plays another one (production) hands it back in tearDown */
    private ?string $bootedEnvironment = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootedEnvironment = (string) $this->app['env'];

        // the answer FeatureSwitch keeps for two seconds is the process's, not the test's
        \App\Support\FeatureSwitch::flush();

        Http::preventStrayRequests();

        // feature:install / upgrade / remove --apply refresh the server they run on (feature:cache, route:cache, queue:restart): a test must never
        // rewrite the checkout's bootstrap/cache/features.php. The layers are off here; the octane step stays real (OctaneReloader is its own fake in the
        // tests that look at it). A test of the refresh itself binds its own PostChangeRefresh.
        $this->app->instance(\App\Features\PostChangeRefresh::class, new class extends \App\Features\PostChangeRefresh {
            protected function call(string $artisan, \Symfony\Component\Console\Output\BufferedOutput $out): int
            {
                return 0;
            }

            protected function featuresFrozen(): bool
            {
                return false;
            }

            protected function routesCached(): bool
            {
                return false;
            }
        });

        $this->guardTheMigrationsTable();

        // A class that can COMMIT (no transaction trait around it) takes its rows back when it ends
        if (self::committedWritesPossible(static::class)) {
            $this->rememberTheDatabase();
        }
    }

    /**
     * The restore of the database after a class that could commit. Same as LeavesTheDatabaseAsItFoundIt's, except for the tables the
     * database itself protects: unit_target_policies refuses DELETE by trigger (insert-only history, on purpose). To put such a table back the
     * triggers of that table are read, dropped, the table restored, and the triggers created again exactly as they were - in a finally, like
     * PurgesUnitTargetPolicyTables does, so a restore that dies half way never leaves the table unguarded.
     *
     * @return list<string> the tables that still differ after the restore
     */
    protected static function putTheDatabaseBack(): array
    {
        // the statics live as long as the process: a class that remembered nothing must not answer for the class before it
        self::$leaked = [];
        self::$leakReport = '';
        if (self::$found === null) {
            return [];
        }

        $found = self::$found;
        self::$found = null;
        self::refuseAForeignDatabase($found['conn']);
        $pdo = self::openOwnConnection($found['conn']);
        $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        $now = self::checksumsOf($pdo, array_keys($found['rows']));
        self::$leaked = array_keys(array_diff_assoc($found['checksums'], $now));
        if (self::$leaked !== [] && static::leaksAreErrors()) {
            self::$leakReport = self::reportOfTheLeak($pdo, $found, self::$leaked);
        }

        foreach ($found['rows'] as $table => $rows) {
            if ($now[$table] === $found['checksums'][$table]) {
                continue;
            }
            try {
                $pdo->exec('DELETE FROM `' . $table . '`');
            } catch (\PDOException $e) {
                if ((string) $e->getCode() !== '45000') {
                    throw $e;
                }
                self::putAGuardedTableBack($pdo, $table, $rows, $found['conn']['database']);

                continue;
            }
            self::insertAll($pdo, $table, $rows, $found['conn']['database']);
        }

        $pdo->exec('SET FOREIGN_KEY_CHECKS=1');

        return array_keys(array_diff_assoc($found['checksums'], self::checksumsOf($pdo, array_keys($found['rows']))));
    }

    /** a table whose triggers refuse DELETE: take the triggers off, restore the rows, put the same triggers back */
    private static function putAGuardedTableBack(\PDO $pdo, string $table, array $rows, string $database): void
    {
        $names = $pdo->prepare('SELECT TRIGGER_NAME FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = ? AND EVENT_OBJECT_TABLE = ?');
        $names->execute([$database, $table]);
        $triggers = [];
        foreach ($names->fetchAll(\PDO::FETCH_COLUMN) as $name) {
            $create = $pdo->query('SHOW CREATE TRIGGER `' . $name . '`')->fetch(\PDO::FETCH_ASSOC);
            $triggers[$name] = $create['SQL Original Statement'];
        }

        try {
            foreach (array_keys($triggers) as $name) {
                $pdo->exec('DROP TRIGGER IF EXISTS `' . $name . '`');
            }
            $pdo->exec('DELETE FROM `' . $table . '`');
            self::insertAll($pdo, $table, $rows, $database);
        } finally {
            foreach ($triggers as $statement) {
                $pdo->exec($statement);
            }
        }
    }

    /**
     * A full run of tests/Feature failed 28 tests that pass on their own: other classes COMMITTED rows (a second PDO in a race test,
     * a seeder that implicitly commits, a plain test with no DatabaseTransactions) and never took them back - ids such as 8400714xx,
     * counters, charge rows, request ids - and the next class found a database that was not the one it had been written for.
     * Measured: 52 of the 225 files that write without a transaction trait left rows in the database.
     *
     * Every class that writes (by its own source or its test base classes') and is not wrapped in a transaction trait is put back
     * row for row when it ends (LeavesTheDatabaseAsItFoundIt: the first setUp remembers every table, tearDownAfterClass restores the ones
     * whose checksum moved). A class that already does it itself (LeavesTheDatabaseAsItFoundIt: it remembers the database at the moment IT
     * chooses, which an earlier snapshot of ours would pre-empt), or says it cleans its own committed rows (a static cleansItsOwnCommittedRows() returning true, which a test-support trait declares), is left alone.
     * A class that needs the rows to stay for the next class is wrong by construction: every class must create what it reads.
     */
    private static function committedWritesPossible(string $class): bool
    {
        static $decided = [];

        if (isset($decided[$class])) {
            return $decided[$class];
        }

        $transactional = ['DatabaseTransactions', 'RefreshDatabase', 'DatabaseMigrations', 'DatabaseTruncation', 'UsesScratchDatabase', 'LeavesTheDatabaseAsItFoundIt'];
        if (method_exists($class, 'cleansItsOwnCommittedRows') && $class::cleansItsOwnCommittedRows()) {
            return $decided[$class] = false;
        }
        $source = '';
        for ($c = $class; $c && $c !== self::class; $c = get_parent_class($c)) {
            foreach (class_uses($c) ?: [] as $trait) {
                $shortName = substr(strrchr('\\' . $trait, '\\'), 1);
                if (in_array($shortName, $transactional, true)) {
                    return $decided[$class] = false;
                }
                foreach (class_uses($trait) ?: [] as $inner) {
                    if (in_array(substr(strrchr('\\' . $inner, '\\'), 1), $transactional, true)) {
                        return $decided[$class] = false;
                    }
                }
            }
            $file = (new \ReflectionClass($c))->getFileName();
            if ($file !== false && ! str_contains(str_replace('\\', '/', $file), '/vendor/')) {
                $source .= (string) file_get_contents($file);
            }
        }

        return $decided[$class] = (bool) preg_match(
            '/DB::(table|insert|update|delete|statement|unprepared|connection)|::create\(|->save\(|factory\(|::query\(\)->(create|insert|update|delete)|->insert\(|->update\(|->delete\(|fillRow|insertGetId|::forceCreate|->truncate\(|->(post|put|patch|delete)(Json)?\(|->call\(|artisan\(|PDO/',
            $source
        );
    }

    /**
     * Encore\Admin\Admin (via
     * Encore\Admin\Traits\HasAssets) keeps every css/js/script/headerJs
     * fragment ANY admin-panel request has ever registered in `public static`
     * arrays, and never clears them — because in production one worker
     * process serves one request at a time and then exits or moves on, the
     * accumulation is invisible there. Laravel's test TestCase boots a brand
     * new Application for every single test, but it does not reload PHP
     * classes: static properties on an already-loaded class survive for the
     * lifetime of the PHPUnit process, across every test in it.
     *
     * MEASURED: app/Admin/bootstrap.php
     * runs on every admin-panel request and unconditionally appends to
     * Admin::$css/$js (`array_merge`, no dedup at write time — dedup only
     * happens when a view finally renders them), and Admin::baseCss()
     * unconditionally `array_unshift`-es a skin stylesheet path onto
     * Admin::$baseCss on every call with no guard against having already
     * added it. Encore\Admin\Traits\HasAssets::headerJs() renders
     * `array_unique(static::$headerJs)` at HasAssets.php:186 — the exact line
     * reported — and $headerJs itself grows
     * by whatever inline JS each admin page pushes, request after request,
     * test after test, in the same process. Enough Security + Regression tests
     * hitting an admin page in one PHPUnit run exhausts memory_limit there.
     *
     * Reset via reflection against the CLASS'S OWN DECLARED DEFAULTS
     * (getDefaultProperties()) rather than a hand-copied literal list: the
     * defaults for $baseCss/$baseJs/$min/$jQuery are meaningful, non-empty
     * asset paths, and hardcoding them here would silently drift the moment
     * the vendor package updates them, resetting every test's assets back to
     * a STALE list instead of an EMPTY one.
     */
    protected function tearDown(): void
    {
        // first, so nothing below that throws can leave a pretended column behind for the next test
        \App\Support\UserColumns::forgetPretending();
        $this->removeTheChildCacheDir();
        $this->resetLaravelAdminAssetStatics();
        // a test that set the environment to production leaves it so: the flushes below are for tests only and refuse to run there
        if ($this->app !== null && $this->bootedEnvironment !== null) {
            $this->app['env'] = $this->bootedEnvironment;
        }
        \Tests\Support\ProviderRegistries::flush();

        parent::tearDown();
    }

    private ?string $childCacheDir = null;

    /**
     * The environment of a child `php artisan` (a test that installs or removes a feature in a scratch server): the cache files Laravel and the
     * module loader write at boot (the services manifest, which also names bootstrap/cache/modules.php, and the packages manifest) go to a
     * folder of this test, so a child that reads other statuses (MODULES_STATUSES_FILE) never overwrites the shared bootstrap/cache of the tree
     * and never breaks a test that runs next to it. Put it first in the child's env: [...$this->childCacheEnv(), 'MODULES_STATUSES_FILE' => ...].
     *
     * Laravel puts base_path() in front of a cache path that does not start with a slash, and on Windows "E:/x" does, so the path is given
     * without its drive letter ("/x" is taken as it is and means the current drive).
     *
     * @return array<string, string>
     */
    protected function childCacheEnv(): array
    {
        if ($this->childCacheDir === null) {
            $dir = rtrim(str_replace('\\', '/', sys_get_temp_dir()), '/') . '/child-cache-' . bin2hex(random_bytes(6));
            mkdir($dir, 0777, true);
            $this->childCacheDir = $dir;
        }
        $path = fn (string $file): string => (string) preg_replace('~^[A-Za-z]:~', '', $this->childCacheDir . '/' . $file);

        return [
            'APP_SERVICES_CACHE' => $path('services.php'),
            'APP_PACKAGES_CACHE' => $path('packages.php'),
            'APP_CONFIG_CACHE' => $path('config.php'),
            'APP_EVENTS_CACHE' => $path('events.php'),
            'APP_ROUTES_CACHE' => $path('routes.php'),
        ];
    }

    /** the folder childCacheEnv() made, with what the children wrote in it */
    protected function childCacheDir(): ?string
    {
        return $this->childCacheDir;
    }

    private function removeTheChildCacheDir(): void
    {
        if ($this->childCacheDir === null) {
            return;
        }
        foreach (glob($this->childCacheDir . '/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->childCacheDir);
        $this->childCacheDir = null;
    }

    private function resetLaravelAdminAssetStatics(): void
    {
        if (! class_exists(\Encore\Admin\Admin::class)) {
            return;
        }

        $reflection = new \ReflectionClass(\Encore\Admin\Admin::class);
        $defaults = $reflection->getDefaultProperties();

        foreach ([
            'script', 'deferredScript', 'style', 'css', 'js', 'html', 'headerJs',
            'manifestData', 'minifyIgnores', 'baseCss', 'baseJs',
            // Laravel-admin-ext/grid-sortable registers one Admin::booting() callback in its provider's boot(), i.e. once per test,
            // and Admin::bootstrap() runs EVERY callback on every admin request: after ~2000 tests a request ran ~2000 of them and cost a
            // growing fraction of a second, so the 960-route sweep of ResourceWriteGuardCanaryTest took 25+ minutes (9 s alone). The next
            // test boots a new application, which registers its own again.
            'bootingCallbacks', 'bootedCallbacks',
        ] as $property) {
            if (! array_key_exists($property, $defaults) || ! $reflection->hasProperty($property)) {
                continue;
            }

            $reflectedProperty = $reflection->getProperty($property);
            $reflectedProperty->setAccessible(true);
            $reflectedProperty->setValue(null, $defaults[$property]);
        }
    }

    /**
     * Several feature test harnesses rebuilt
     * their own scratch schema by enumerating every live table with
     * `SHOW TABLES` and `DROP TABLE IF EXISTS`-ing everything not on a
     * hardcoded "protected" allowlist. `migrations` was never on that
     * allowlist, so every run of those suites silently dropped it — with no
     * migrate:fresh to rebuild it afterwards — and the next unrelated test to
     * touch the shared base database found it empty or missing entirely.
     *
     * This throws the instant that exact shape recurs on the base
     * connection, instead of letting it vanish silently again. Two real,
     * legitimate call sites have to stay unblocked, so the match is narrow:
     *
     *   - RefreshDatabase's own migrate:fresh drops every table (hundreds) in
     *     ONE statement with no "IF EXISTS" at all
     *     (Illuminate\Database\Schema\Grammars\MySqlGrammar::compileDropAllTables);
     *     the buggy shape is always a short, explicit `DROP TABLE IF EXISTS`
     *     list.
     *   - MigrationRecordsHaveFilesTest inserts and then deletes ONE named row
     *     through a WHERE clause; the buggy shape is an unconditional wipe.
     *
     * Scratch connections (a feature's migration test and its siblings, which
     * build their own throwaway database and point database.default at it)
     * are untouched: the hook is attached to one connection object — the base
     * one, resolved here before any test gets a chance to switch the default —
     * and never fires for a different connection instance.
     *
     * Illuminate's test TestCase boots a brand new Application (and therefore
     * a brand new DatabaseManager and connection objects) for every single
     * test, so this has to run every setUp — a flag that survives across
     * tests would only ever reach the first test's connection, which is torn
     * down with everything else once that test finishes. Keyed on the
     * connection object itself (not a static bool) so re-running it every
     * test is idempotent instead of stacking duplicate callbacks if a
     * connection object is ever reused.
     */
    private function guardTheMigrationsTable(): void
    {
        $connection = DB::connection();

        if ($connection->getDriverName() !== 'mysql') {
            return;
        }

        self::$migrationsTableGuardInstalledOn ??= new \WeakMap();

        if (self::$migrationsTableGuardInstalledOn->offsetExists($connection)) {
            return;
        }

        self::$migrationsTableGuardInstalledOn->offsetSet($connection, true);

        $connection->beforeExecuting(function (string $query): void {
            $sql = trim($query);

            if (preg_match('/^drop\s+table\s+if\s+exists\s+(.+)$/i', $sql, $matches)) {
                $tables = array_map(
                    static fn (string $table) => trim($table, " `\t\n\r\0\x0B;"),
                    explode(',', $matches[1])
                );

                if (in_array('migrations', $tables, true)) {
                    self::failMigrationsTableTouched($sql);
                }

                return;
            }

            if (preg_match('/^truncate\s+(table\s+)?`?migrations`?\s*;?$/i', $sql)
                || preg_match('/^delete\s+from\s+`?migrations`?\s*;?$/i', $sql)
            ) {
                self::failMigrationsTableTouched($sql);
            }
        });
    }

    private static function failMigrationsTableTouched(string $sql): void
    {
        throw new RuntimeException(
            'Guard tripped: a test tried to run ['
            . $sql . '] against the `migrations` table on the base test database. '
            . 'This is the exact shape that silently emptied it before. Build/drop '
            . 'test schema in a dedicated scratch database instead of touching the shared one.'
        );
    }
}
