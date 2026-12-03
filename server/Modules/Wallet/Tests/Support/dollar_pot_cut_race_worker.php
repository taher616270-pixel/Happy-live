<?php

/**
 * One side of the dollar pot cut race (see Modules\Wallet\Tests\Feature\DollarPotsCutRaceTest). A real process, released by the barrier.
 *
 *   php dollar_pot_cut_race_worker.php <userId> <usd>   - prints DONE or EXC <exception class> <message>
 */
$root = dirname(__DIR__, 4);
chdir($root);
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

[, $userId, $usd] = $argv;
Tests\Support\TwoProcessRace::arrive();

try {
    Illuminate\Support\Facades\DB::transaction(fn () => Modules\Wallet\Support\DollarPots::cut('user', (int) $userId, $usd));
    echo "DONE\n";
} catch (Throwable $e) {
    echo 'EXC ' . get_class($e) . ' ' . substr($e->getMessage(), 0, 120) . "\n";
}
