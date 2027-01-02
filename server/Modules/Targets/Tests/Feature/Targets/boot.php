<?php
// shared boot for the race workers
$_SERVER['CACHE_DRIVER'] = $_ENV['CACHE_DRIVER'] = 'array';
$_SERVER['CACHE_STORE'] = $_ENV['CACHE_STORE'] = 'array';
putenv('CACHE_DRIVER=array'); putenv('CACHE_STORE=array');
$root = getenv('QA_ROOT');
require $root . '/vendor/autoload.php';
try {
    $app = require $root . '/bootstrap/app.php';
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
} catch (Throwable $e) { fwrite(STDERR, 'BOOT FAILED: ' . $e->getMessage() . "\n"); exit(2); }
set_exception_handler(function (Throwable $e): void { fwrite(STDERR, 'UNCAUGHT: ' . get_class($e) . ': ' . $e->getMessage() . "\n"); exit(2); });
config(['database.connections.mysql.database' => $argv[1], 'queue.default' => (getenv('QA_QUEUE') ?: 'sync'), 'cache.default' => 'array']);
Illuminate\Support\Facades\DB::purge('mysql');
Illuminate\Support\Facades\Cache::forever('host_agency', 1);
function qa_wait_until(int $micro): void { while ((int) (microtime(true) * 1000000) < $micro) { usleep(200); } }
function qa_now_ms(): int { return (int) (microtime(true) * 1000); }
