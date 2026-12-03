<?php

// Worker for MallBuyConcurrentSameWareTest (#646): one PHP PROCESS that waits at the barrier, then makes one purchase or
// one gift through MallService. Last line printed: ok | refused:<message> | EXC <class>.
//   php mall_purchase_race_worker.php buy  <buyerId> <wareId>
//   php mall_purchase_race_worker.php send <payerId> <wareId> <receiverId>

$root = dirname(__DIR__, 4);
chdir($root);
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

[$self, $mode, $userId, $wareId] = $argv;
$receiverId = $argv[4] ?? null;

$user = App\Models\User::findOrFail((int) $userId);
$mall = $app->make(Modules\Mall\Services\MallService::class);

Tests\Support\TwoProcessRace::arrive();

try {
    $response = $mode === 'send'
        ? $mall->sendWare($user, (int) $wareId, (int) $receiverId, 1)
        : $mall->buyWares($user, (int) $wareId, 1);
    $data = $response->getData(true);
    echo (($data['success'] ?? $data['status'] ?? false) ? 'ok' : 'refused:' . substr((string) ($data['message'] ?? ''), 0, 50)) . "\n";
} catch (\Throwable $e) {
    echo 'EXC ' . get_class($e) . ': ' . substr($e->getMessage(), 0, 60) . "\n";
}
