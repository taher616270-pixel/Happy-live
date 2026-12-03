<?php

/**
 * php tools/big-number-columns.php [--json]
 * Prints the columns of the connected database (the .env one) that cannot hold 9e15 (see tools/lib/big-number-columns.php).
 * Run it on a database migrated with every feature open, then update tests/baselines/big-number-columns-ratchet.json.
 */
require __DIR__.'/lib/big-number-columns.php';
require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$found = BigNumberColumns::violations(Illuminate\Support\Facades\DB::connection()->getPdo());
if (in_array('--json', $argv, true)) {
    echo json_encode($found, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), "\n";
    exit(0);
}
foreach ($found as $k => $type) {
    echo $k, '  ', $type, "\n";
}
echo count($found), " columns\n";
echo 'not judged (dated backup tables): ', implode(', ', BigNumberColumns::backupTables(Illuminate\Support\Facades\DB::connection()->getPdo())) ?: 'none', "\n";
