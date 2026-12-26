<?php

/**
 * The other side of a real deadlock (DeadlockedJobLeavesTheWorkerUsableTest), in its own process and on its own connection.
 * It writes forty rows first, so InnoDB, which ends the transaction that changed less, always picks the test's one.
 *
 * argv: <expected database> <id of the row the test locks> <id of the row this side locks>
 * Prints HOLDING when it has its own row, waits for a line on stdin, asks for the test's row, commits, prints DONE.
 */
ini_set('display_errors', 'stderr');

use Illuminate\Support\Facades\DB;

[, $expectedDatabase, $testsRow, $ownRow] = $argv;

$root = dirname(__DIR__, 3);
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

if (DB::connection()->getDatabaseName() !== $expectedDatabase) {
    fwrite(STDERR, 'refusing: not the test database' . PHP_EOL);
    exit(2);
}
DB::statement('SET SESSION innodb_lock_wait_timeout = 20');

DB::transaction(function () use ($testsRow, $ownRow) {
    foreach (range(1, 40) as $i) {
        DB::table('settings')->insert(['key' => 'deadlock-partner-' . $i, 'value' => 'x']);
    }
    DB::table('settings')->where('id', $ownRow)->update(['value' => 'partner']);
    fwrite(STDOUT, "HOLDING\n");
    fflush(STDOUT);
    fgets(STDIN);
    DB::table('settings')->where('id', $testsRow)->update(['value' => 'partner']);
});

echo "DONE\n";
