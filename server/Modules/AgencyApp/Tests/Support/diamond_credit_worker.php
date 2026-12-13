<?php

// Worker for DiamondCreditRaceTest (WLT-3c): one PHP PROCESS that waits at the gate, then runs one keyed DiamondCredit.
//   php diamond_credit_worker.php <userId> <diamonds> <key>

$root = dirname(__DIR__, 4);
chdir($root);
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

[$self, $userId, $diamonds, $key] = $argv;

Tests\Support\TwoProcessRace::arrive();

try {
    $r = Modules\AgencyApp\Services\Diamonds\DiamondCredit::credit((int) $userId, (int) $diamonds, Modules\AgencyApp\Enum\UserDiamondLogType::GIFT_ROOM_AUDIO, $key);
    echo ($r->replayed ? 'REPLAYED' : 'CREDITED') . "\n";
} catch (\Throwable $e) {
    echo 'EXC ' . get_class($e) . "\n";
}
