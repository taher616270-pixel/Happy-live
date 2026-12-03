<?php

// Worker for CoinRateRaceTest: one PHP PROCESS that waits at the gate, then changes the coin price of the race's own scratch table.
//   php coin_rate_race_worker.php <newRate> <table>

$root = dirname(__DIR__, 4);
chdir($root);
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

[, $rate, $table] = $argv;
Tests\Support\TwoProcessRace::arrive();

$price = new class($table) extends Modules\Wallet\Support\CoinRate {
    public function __construct(private string $scratch)
    {
    }

    protected function table(): string
    {
        return $this->scratch;
    }
};

try {
    echo json_encode($price->change((int) $rate, (string) (int) $rate, 1)) . "\n";
} catch (Throwable $e) {
    echo json_encode(['status' => 'EXC', 'msg' => get_class($e) . ': ' . substr($e->getMessage(), 0, 160)]) . "\n";
}
