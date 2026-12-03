<?php

/**
 * The Regression suite runs against a real MySQL database (appgo_qa_test) and flushes
 * the file cache in every setUp. Two runs at once therefore delete each other's
 * cache directories mid-iteration (UnexpectedValueException out of
 * FilesystemIterator) and deadlock each other's transactions — producing dozens
 * of failures that look like code regressions and are not. That happened three
 * times in one session before anyone noticed the two runs overlapping.
 *
 * An exclusive lock makes the second run say so instead, immediately.
 */
/**
 * The lock is per database, not global. Runs that share a database contend;
 * runs pointed at their own database do not, which is what lets several
 * suites work in parallel without corrupting one another.
 */
/**
 * Rendering an admin screen builds the whole page in memory, and this suite
 * renders hundreds of them in one process. At PHP's usual 512M the run dies
 * partway with "Allowed memory size exhausted" - 783 times in one sweep here,
 * at 95% of the way through. That reads as a broken product and is not one,
 * so the suite asks for the headroom it actually needs.
 */
if ((int) ini_get('memory_limit') !== -1) {
    ini_set('memory_limit', '2G');
}

require_once __DIR__ . '/TestDatabase.php';

// One resolver for both bootstraps and for the schema guard test, because two
// copies of this logic are how the suite came to migrate one database and test
// another for four days.
$suiteDatabase = Tests\TestDatabase::name();

// A schema behind the migrations makes every guard here skip, and PHPUnit does
// not count a skip as a failure. This suite covers money accounting; it must
// never report on work it did not do.
Tests\TestDatabase::refuseIfSchemaIsBehind(static function (string $headline, string $detail): void {
    fwrite(STDERR, PHP_EOL . "  [41;97m  {$headline}  [0m" . PHP_EOL . PHP_EOL . $detail . PHP_EOL . PHP_EOL);
    exit(1);
});

// The same lock file name as tests/bootstrap.php, and that is the point: the
// lock guards the DATABASE, so it has to be one name per database rather than
// one name per PHPUnit config. It was 'appgo-regression-suite-<db>' here and
// 'appgo-suite-lock-<db>' there, which meant a phpunit.xml run and a
// phpunit.regression.xml run aimed at the same database took two different locks and
// neither noticed the other. Two of them were running side by side on
// appgo_refresh_suite while this was being written -- and eight tests in the
// other suite use RefreshDatabase, which drops every table.
$lockPath = sys_get_temp_dir() . '/appgo-suite-lock-' . ($suiteDatabase ?: 'default') . '.lock';

// The suite flushes the file cache in every setUp, so each database gets its
// own cache directory too. Sharing one is the other half of the same race.
$_SERVER['CACHE_FILE_PATH'] = __DIR__ . '/../storage/framework/cache/' . ($suiteDatabase ?: 'data');

// Two more pieces of shared disk that the per-database lock does not cover,
// because they are not the database. Both matter when
// several of these run at once, and both already mattered whenever two agents ran
// two databases side by side.
//
// Storage::fake() empties its directory before every use, and the directory is
// storage/framework/testing/disks/<disk> for everyone. Forty-odd guards here
// call it -- one run wiping another's uploaded fixture mid-assertion is a red
// test that describes nothing. Laravel already namespaces that path by
// $_SERVER['TEST_TOKEN'] (Support/Facades/Storage.php), so the database name is
// the token. Setting it alone changes nothing else: the database-swapping
// callbacks in Testing/ParallelTesting.php need LARAVEL_PARALLEL_TESTING as
// well, and nothing here sets that.
$_SERVER['TEST_TOKEN'] = $suiteDatabase ?: 'default';

// Blade compiles a view by writing the compiled file and then including it. Two
// processes compiling the same view into one directory can include what the
// other has half-written, which surfaces as a syntax error inside a framework
// file and looks nothing like its cause. This suite renders hundreds of admin
// screens, so it is the one most exposed to it.
$_SERVER['VIEW_COMPILED_PATH'] = __DIR__ . '/../storage/framework/views/' . ($suiteDatabase ?: 'default');

if (! is_dir($_SERVER['VIEW_COMPILED_PATH'])) {
    mkdir($_SERVER['VIEW_COMPILED_PATH'], 0777, true);
}

if (! is_dir(dirname($lockPath))) {
    mkdir(dirname($lockPath), 0777, true);
}

$lock = fopen($lockPath, 'c');

if ($lock === false || ! flock($lock, LOCK_EX | LOCK_NB)) {
    fwrite(STDERR, PHP_EOL
        . 'The Regression suite is already running in another process.' . PHP_EOL
        . 'It uses one MySQL database and one file cache, so a second run corrupts both.' . PHP_EOL
        . 'Wait for the first run to finish, then start this one.' . PHP_EOL . PHP_EOL);
    exit(1);
}

// Held for the lifetime of this process; released when it exits.
$GLOBALS['__regression_suite_lock'] = $lock;

// The settings() JSON store, per database for the same reason as the cache
// above; see tests/bootstrap.php.
$_SERVER['APP_SETTINGS_PATH'] = __DIR__ . '/../storage/framework/testing/settings/' . ($suiteDatabase ?: 'default') . '.json';
if (! is_dir(dirname($_SERVER['APP_SETTINGS_PATH']))) {
    mkdir(dirname($_SERVER['APP_SETTINGS_PATH']), 0777, true);
}
@unlink($_SERVER['APP_SETTINGS_PATH']);

require __DIR__ . '/../vendor/autoload.php';
