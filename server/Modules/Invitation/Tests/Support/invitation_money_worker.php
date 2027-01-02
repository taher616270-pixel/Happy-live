<?php

// Worker for InvitationMoneyRaceTest: ONE PHP PROCESS that boots the app, waits at the barrier, then makes ONE raced call.
// The last line printed is the answer (EXC <class> when the call threw: a deadlock is an exception here).
//   php invitation_money_worker.php extract_held <inviterId>                   InvitationEarnings::extract, held 400 ms right after it has locked and claimed the rows and
//                                                                              before it credits the balance (it touches a file when it is holding them)
//   php invitation_money_worker.php book_held <inviteeId> <amount> <chargeId>  InvitationCommission::book (the class the recharge port binds), started only once the
//                                                                              extract holds the rows: the window a booking of the same inviter arrives in by luck once
//                                                                              in a long while, made certain -> booked

$root = dirname(__DIR__, 4);
chdir($root);
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$action = $argv[1] ?? '';
$args = array_slice($argv, 2);
// a file in the race's own temp folder: the extract says "I hold the rows" and the booking starts after it
$holding = dirname((string) getenv('TWO_PROCESS_RACE_BARRIER')) . DIRECTORY_SEPARATOR . 'the-extract-holds-the-rows';

switch ($action) {
    case 'extract_held':
        Illuminate\Support\Facades\DB::listen(function ($query) use ($holding) {
            if (str_starts_with($query->sql, 'update `user_earn_invitations` set `is_claimed`')) {
                touch($holding);
                usleep(400000);
            }
        });
        $ledger = $app->make(Modules\Invitation\Services\InvitationEarnings::class);
        $call = fn () => $ledger->extract((int) $args[0])['status'];
        break;
    case 'book_held':
        $commission = $app->make(Modules\Invitation\Services\InvitationCommission::class);
        $call = function () use ($commission, $args, $holding) {
            for ($wait = 0; ! file_exists($holding) && $wait < 20000; $wait++) {
                usleep(500);
            }
            $commission->book((int) $args[0], $args[1], (int) $args[2], 'gateway');

            return 'booked';
        };
        break;
    default:
        echo "EXC unknown action\n";
        exit(2);
}

Tests\Support\TwoProcessRace::arrive();

try {
    echo $call() . "\n";
} catch (\Throwable $e) {
    echo 'EXC ' . get_class($e) . ': ' . substr(preg_replace('/\s+/', ' ', $e->getMessage()), 0, 160) . "\n";
}
