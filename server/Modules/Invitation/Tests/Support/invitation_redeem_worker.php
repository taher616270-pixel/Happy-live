<?php

// Worker for InvitationClaimRaceTest: one PHP PROCESS that waits at the barrier, then redeems ONE invitation.
// Last line printed: ok | already | EXC <class>.   php invitation_redeem_worker.php <parentId> <invitedId>

$root = dirname(__DIR__, 4);
chdir($root);
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

[$self, $parentId, $invitedId] = $argv;

$redeemer = $app->make(Modules\Invitation\Services\InvitationRedeemer::class);

Tests\Support\TwoProcessRace::arrive();

try {
    $redeemer->redeem((int) $parentId, (int) $invitedId);
    echo "ok\n";
} catch (\Throwable $e) {
    echo ($e->getMessage() === 'already_invited' ? 'already' : 'EXC ' . get_class($e)) . "\n";
}
