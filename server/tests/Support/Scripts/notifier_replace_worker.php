<?php

// Worker for NotifierReplaceRaceTest: one PHP PROCESS that waits at the barrier, then makes ONE Notifier::send with opts.replace.
// Last line printed: ok | EXC <class>: <message>.
//   php notifier_replace_worker.php <recipient id> <sender id> <hours> <since: unix time> [plain | read-committed | in-transaction]
//
//   plain            the send runs on its own, under the database's own isolation level (REPEATABLE READ)
//   read-committed   the same, under READ COMMITTED (no gap locks: only the code's own serialisation holds the second send back)
//   in-transaction   the send is called inside the caller's transaction, which already holds its snapshot (a read made before the other
//                    process committed): the lock must last to the caller's commit, and the lookup must see the other's committed row

use Illuminate\Support\Facades\DB;

$root = dirname(__DIR__, 3);
chdir($root);
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

[$self, $recipient, $sender, $hours, $since] = $argv;
$mode = $argv[5] ?? 'plain';

// A real race needs both processes to be between "is there a row of this?" and "write it" at the same time. That window is a few
// milliseconds, so each process stays 400 ms after it has looked for the row: a send that did not make the other wait would have both
// lookups done before either write, and add two rows. (The listener is this worker's; the code under test knows nothing of it.)
DB::listen(function ($query) {
    if (str_starts_with(strtolower($query->sql), 'select') && str_contains($query->sql, 'from `official_messages`')) {
        usleep(400_000);
    }
});

if ($mode === 'read-committed') {
    DB::statement('SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED');
}

$to = App\Models\User::query()->findOrFail((int) $recipient);

if ($mode === 'in-transaction') {
    DB::beginTransaction();
    // the caller's snapshot is taken here, before the other process has written anything
    DB::table('users')->where('id', (int) $recipient)->value('id');
}

Tests\Support\TwoProcessRace::arrive();

try {
    App\Services\Notifications\Notifier::send('account_banned', $to, ['hours' => (int) $hours], ['fromUserId' => (int) $sender, 'replace' => ['since' => (int) $since]]);
    if ($mode === 'in-transaction') {
        DB::commit();
    }
    echo "ok\n";
} catch (\Throwable $e) {
    if (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
    echo 'EXC ' . get_class($e) . ': ' . substr((string) preg_replace('/\s+/', ' ', $e->getMessage()), 0, 300) . "\n";
}
