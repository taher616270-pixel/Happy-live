<?php

// Worker for BanSeqIsAtomicAcrossProcessesTest: a separate PHP PROCESS that hands out ban event numbers
// for one user on a cache shared with its siblings (a directory). Not a test and not loaded by PHPUnit.
//   php ban_seq_worker.php <how many> <go file> <cache dir> <user id>
//
// It does NOT boot the framework: six workers booting it at once raced on its compiled files and some
// exited silently before doing anything. All it needs is a container with a config and a file cache, which
// is exactly what Cache::lock / add / increment and now() reach for.

error_reporting(0);
ini_set('display_errors', '0');

require dirname(__DIR__, 2) . '/vendor/autoload.php';

[$self, $count, $goFile, $dir, $userId] = $argv;
@mkdir($dir, 0777, true);

$app = new Illuminate\Container\Container();
$app->instance('config', new Illuminate\Config\Repository([
    'cache' => [
        'default' => 'file',
        'stores' => ['file' => ['driver' => 'file', 'path' => $dir, 'lock_path' => $dir]],
        'prefix' => 'seqtest',
    ],
]));
$app->instance('files', new Illuminate\Filesystem\Filesystem());
$app->singleton('cache', fn ($app) => new Illuminate\Cache\CacheManager($app));
Illuminate\Support\Facades\Facade::setFacadeApplication($app);

$user = new App\Models\User();
$user->id = (int) $userId;
$enforcer = new App\Domain\Services\BanEnforcer();

// Deterministic start: say we are booted, then spin until the test creates the go file (no clock guess).
touch($goFile . '.ready.' . getmypid());
$giveUpAt = microtime(true) + 60;
while (! file_exists($goFile)) {
    if (microtime(true) > $giveUpAt) {
        exit(3); // the test died before releasing us: do not stay behind as an orphan
    }
    usleep(200);
}

$out = [];
for ($i = 0; $i < (int) $count; $i++) {
    $out[] = $enforcer->nextSeq($user);
}
echo implode(',', $out), "\n";
