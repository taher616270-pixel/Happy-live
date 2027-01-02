<?php

// Worker for InvitationClaimRaceTest: one PHP PROCESS that waits at the barrier, then makes ONE InvitationEarnings::extract() call.
// Last line printed: the status of the extract (success | empty | stopped | limit_exceeded) | EXC <class>.
//   php invitation_extract_worker.php <parentId>

$root = dirname(__DIR__, 4);
chdir($root);
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

[$self, $parentId] = $argv;

$ledger = $app->make(Modules\Invitation\Services\InvitationEarnings::class);

Tests\Support\TwoProcessRace::arrive();

try {
    echo $ledger->extract((int) $parentId)['status'] . "\n";
} catch (\Throwable $e) {
    echo 'EXC ' . get_class($e) . "\n";
}
