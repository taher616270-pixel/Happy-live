<?php
// Run in its own process by EarningsTransferSwitchRaceTest: boots, reports ready, waits for the go file, then turns one user's earnings-transfer switch
// over once, the way the profile's POST does (EarningsTransferSwitchController::toggle).
// usage: php earnings_transfer_toggle_worker.php <user id> <go file>   (it reports ready by creating <go file>.<pid>, then waits for <go file>)

$root = dirname(__DIR__, 5);
chdir($root);
putenv('APP_ENV=testing');
$_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = 'testing';

require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$id = (int) ($argv[1] ?? 0);
$go = (string) ($argv[2] ?? '');
file_put_contents($go . '.' . getmypid(), 'ready');
$deadline = microtime(true) + 120;
while (! is_file($go) && microtime(true) < $deadline) {
    usleep(100);
}
Modules\Wallet\Admin\Controllers\EarningsTransferSwitchController::toggle($id);
echo 'ok';
