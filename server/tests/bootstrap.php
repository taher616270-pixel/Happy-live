<?php

/**
 * The test suite is destructive and it ships.
 *
 * Eight tracked tests use RefreshDatabase, which runs migrate:fresh - it drops
 * every table before it rebuilds them. The file that points those tests at a
 * throwaway database, .env.testing, is excluded by .gitignore:9, so a buyer
 * never receives it. Laravel then falls back to .env, which on any real install
 * is the live database: users, accounts, balances. One `php artisan test` in the
 * wrong directory destroys the platform, with no prompt and no warning.
 *
 * So the suite refuses to start unless it can prove it is aimed somewhere safe.
 * Both checks run before Laravel boots and before a single migration executes.
 *
 * The lock solves a second problem: two suites against one database drop the
 * schema underneath each other, and the survivor reports whatever half-built
 * state it happened to read. Serialised runs make the second one say so.
 */

require_once __DIR__ . '/TestDatabase.php';

$fail = static function (string $headline, string $detail): void {
    fwrite(STDERR, PHP_EOL . "  \033[41;97m  {$headline}  \033[0m" . PHP_EOL . PHP_EOL . $detail . PHP_EOL . PHP_EOL);
    exit(1);
};

$readDatabaseName = static function (string $file): ?string {
    if (! is_readable($file)) {
        return null;
    }

    foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (preg_match('/^\s*DB_DATABASE\s*=\s*"?([^"\s#]*)"?/', $line, $found)) {
            return $found[1];
        }
    }

    return null;
};

$root = dirname(__DIR__);
// modules_statuses.json is not tracked (feature:install writes it): a fresh checkout has none, and a base alone is every module off.
if (! is_file($root . '/modules_statuses.json')) {
    $defaults = [];
    foreach (glob($root . '/Modules/*', GLOB_ONLYDIR) ?: [] as $moduleDir) {
        $defaults[basename($moduleDir)] = false;
    }
    ksort($defaults);
    file_put_contents($root . '/modules_statuses.json', json_encode($defaults === [] ? new stdClass() : $defaults, JSON_PRETTY_PRINT) . PHP_EOL);
}
$applicationDatabase = $readDatabaseName($root . '/.env');
// Tests\TestDatabase resolves this exactly the way the booting application
// will, and the schema gate below asks it the same question. A suite that
// drops every table owns its database outright rather than borrowing
// whichever one .env.testing happens to name.
$testingDatabase = Tests\TestDatabase::name();

// One fixed test database per checkout: `appgo_test`, plus `_<TEST_DB_SUFFIX>` when several runs share one MySQL server (the suffix comes from
// the environment or from .env.testing). A copy named after anything else is refused: a pile of ad-hoc copies makes every schema lookup crawl
// information_schema for minutes.
$testDatabaseSuffix = (string) ($_SERVER['TEST_DB_SUFFIX'] ?? getenv('TEST_DB_SUFFIX') ?: '');
if ($testDatabaseSuffix === '') {
    foreach (is_readable($root . '/.env.testing') ? file($root . '/.env.testing', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [] as $line) {
        if (preg_match('/^\s*TEST_DB_SUFFIX\s*=\s*"?([^"\s#]*)"?/', $line, $found)) {
            $testDatabaseSuffix = $found[1];
        }
    }
}
$expectedTestDatabase = 'appgo_test' . ($testDatabaseSuffix !== '' ? '_' . $testDatabaseSuffix : '');

if (preg_match('/^[a-z0-9]{0,20}$/', $testDatabaseSuffix) !== 1) {
    $fail('TEST_DB_SUFFIX IS NOT A SUFFIX', "  [{$testDatabaseSuffix}] must be lower case letters and digits only (at most 20).");
}

if (is_string($testingDatabase) && $testingDatabase !== ''
    && str_starts_with($testingDatabase, 'appgo_test')
    && $testingDatabase !== $expectedTestDatabase) {
    $fail('ONE FIXED TEST DATABASE', <<<TEXT
  {$testingDatabase} is not this checkout's test database.

  The test database is named  {$expectedTestDatabase}  (appgo_test, plus _<suffix> when
  TEST_DB_SUFFIX is set), and a new copy is never made: the pile of copies made every
  schema lookup crawl.

  Run with DB_DATABASE={$expectedTestDatabase}.
TEXT);
}

if ($testingDatabase === null || $testingDatabase === '') {
    $fail('THE TEST SUITE WOULD DESTROY YOUR DATABASE', <<<TEXT
  This suite runs migrate:fresh, which DROPS EVERY TABLE.

  It has no .env.testing to aim at, so it would fall back to .env
  and drop:  {$applicationDatabase}

  Create .env.testing (copy .env.testing.example) and point
  DB_DATABASE at an empty database that exists only for tests.
TEXT);
}

if ($applicationDatabase !== null && $testingDatabase === $applicationDatabase) {
    $fail('THE TEST SUITE WOULD DESTROY YOUR DATABASE', <<<TEXT
  This suite runs migrate:fresh, which DROPS EVERY TABLE.

  .env.testing and .env name the same database:  {$testingDatabase}

  Point DB_DATABASE in .env.testing at a separate, empty database.
TEXT);
}

// Aimed somewhere safe is not the same as aimed somewhere current. A database
// behind the migrations turns the guards into skips, and a skip used to exit 0.
Tests\TestDatabase::refuseIfSchemaIsBehind($fail);

// The file cache is flushed in setUp by several suites, so two runs sharing one
// cache directory delete each other's entries mid-iteration. Per database, like
// the lock, so runs aimed at different databases stay out of each other's way.
$_SERVER['CACHE_FILE_PATH'] = $root . '/storage/framework/cache/' . $testingDatabase;

// Same reasoning, for the two shared directories the lock does not cover.
// Storage::fake() empties storage/framework/testing/disks/<disk> before every
// use, and Blade can include a compiled view another process is still writing.
// Laravel namespaces the fake disks by $_SERVER['TEST_TOKEN'] on its own, so
// the database name is the token; the compiled views need saying explicitly.
// TEST_TOKEN by itself does not switch databases: that needs
// LARAVEL_PARALLEL_TESTING too, which nothing here sets.
$_SERVER['TEST_TOKEN'] = $testingDatabase;
$_SERVER['VIEW_COMPILED_PATH'] = $root . '/storage/framework/views/' . $testingDatabase;

if (! is_dir($_SERVER['VIEW_COMPILED_PATH'])) {
    mkdir($_SERVER['VIEW_COMPILED_PATH'], 0777, true);
}

// Per database, so runs pointed at separate databases never contend -- and one
// name per database, not one per PHPUnit config, so a phpunit.regression.xml run
// aimed at this same database contends with this one the way it must.
$lockPath = sys_get_temp_dir() . '/appgo-suite-lock-' . $testingDatabase . '.lock';

if (! is_dir(dirname($lockPath))) {
    mkdir(dirname($lockPath), 0777, true);
}

$lock = fopen($lockPath, 'c');

if ($lock === false || ! flock($lock, LOCK_EX | LOCK_NB)) {
    $fail('ANOTHER TEST RUN IS ALREADY USING THIS DATABASE', <<<TEXT
  Two suites sharing one database drop the schema underneath each
  other, and whichever survives reports a half-built result.

  Wait for the other run to finish, or give this one its own
  database in .env.testing.
TEXT);
}

// Held for the lifetime of the process; released when PHP exits.
$GLOBALS['__test_suite_lock'] = $lock;

// settings() is a JSON file on disk, and model observers write it (a feature's model observer
// stamps an update-time key on every enabled item change). Left alone, every run
// rewrote the developer's storage/app/settings.json and every other run's view
// of it. One file per database, emptied under the lock, so each run starts from
// the state a fresh clone has: no settings file at all.
$_SERVER['APP_SETTINGS_PATH'] = $root . '/storage/framework/testing/settings/' . $testingDatabase . '.json';
if (! is_dir(dirname($_SERVER['APP_SETTINGS_PATH']))) {
    mkdir(dirname($_SERVER['APP_SETTINGS_PATH']), 0777, true);
}
@unlink($_SERVER['APP_SETTINGS_PATH']);

require __DIR__ . '/../vendor/autoload.php';
