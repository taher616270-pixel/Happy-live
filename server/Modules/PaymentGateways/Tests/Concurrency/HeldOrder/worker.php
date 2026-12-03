<?php
/**
 * One press of "Deliver" on a held order (a real OS process: only separate connections contending for the same coin_logs row can show a double
 * credit; proc_open because pcntl_fork does not exist on Windows - the way Modules/LuckyBox/Tests/Concurrency does it).
 *
 * Usage: php worker.php <database> <coinLogId> <adminId> <startAtMicrotime>
 * Prints the answer of HeldOrderDelivery::deliver on stdout.
 */
$_SERVER['CACHE_DRIVER'] = $_ENV['CACHE_DRIVER'] = 'array';
$_SERVER['CACHE_STORE'] = $_ENV['CACHE_STORE'] = 'array';
putenv('CACHE_DRIVER=array');
putenv('CACHE_STORE=array');

require __DIR__ . '/../../../../../vendor/autoload.php';

try {
    $app = require __DIR__ . '/../../../../../bootstrap/app.php';
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
} catch (Throwable $e) {
    fwrite(STDERR, 'BOOT FAILED: ' . get_class($e) . ': ' . $e->getMessage() . "\n");
    exit(2);
}

set_exception_handler(function (Throwable $e): void {
    fwrite(STDERR, 'UNCAUGHT: ' . get_class($e) . ': ' . $e->getMessage() . "\n");
    exit(2);
});

[$database, $coinLogId, $adminId, $startAt] = array_slice($argv, 1);

config(['database.connections.mysql.database' => $database, 'cache.default' => 'array']);
Illuminate\Support\Facades\DB::purge('mysql');

// no push from a test process
$app->instance(App\Services\Notifications\Notifier::class, new class extends App\Services\Notifications\Notifier {
    public function __construct() {}

    public function deliver(string $event, mixed $to, array $vars = [], array $opts = []): array
    {
        return ['push' => 0, 'in_app' => 0, 'panel' => 0, 'email' => 0, 'skipped' => 'test'];
    }
});

while (microtime(true) < (float) $startAt) {
    usleep(200);
}

try {
    fwrite(STDOUT, (new Modules\PaymentGateways\Services\HeldOrderDelivery())->deliver((int) $coinLogId, (int) $adminId) . "\n");
} catch (Throwable $e) {
    fwrite(STDERR, get_class($e) . ': ' . $e->getMessage() . "\n");
    exit(1);
}
exit(0);
