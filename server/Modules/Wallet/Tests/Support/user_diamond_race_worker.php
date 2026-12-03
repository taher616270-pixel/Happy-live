<?php

/**
 * One side of a user diamond exchange race (see Modules\Wallet\Tests\Feature\UserDiamondExchangeRaceTest). A real process, released by TwoProcessRace.
 *
 *   php user_diamond_race_worker.php <userId> <amount> <key>   - prints the service's answer as JSON
 */
$root = dirname(__DIR__, 4);
chdir($root);
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

[, $userId, $amount, $key] = $argv;
Tests\Support\TwoProcessRace::arrive();

try {
    echo json_encode($app->make(Modules\Wallet\Services\Diamonds\UserDiamondExchange::class)->exchange((int) $userId, (int) $amount, $key)) . "\n";
} catch (Throwable $e) {
    echo json_encode(['status' => 'EXC', 'msg' => get_class($e) . ': ' . substr($e->getMessage(), 0, 160)]) . "\n";
}
