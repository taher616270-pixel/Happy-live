<?php

// One contender of BannerRequestConcurrencyTest, run as its own PHP process against the test database.
// usage: php concurrency_worker.php reject <request> <startAt> <decidedBy> <requester> <paidRound> <coins> <payerId>
chdir(dirname(__DIR__, 6));
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

[, $mode, $request, $start, $by, $requester, $round, $coins, $payer] = $argv;

while (microtime(true) < (float) $start) {
    usleep(200);
}

try {
    echo app(Modules\Banners\Services\BannerRequestDecisions::class)->reject((int) $request, (int) $by, 'W') ? 'REJECTED' : 'TURNED_AWAY';
} catch (Throwable $e) {
    echo 'EX ' . get_class($e) . ': ' . substr($e->getMessage(), 0, 160);
}
