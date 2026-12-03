<?php

/**
 * One side of the race on one dollar pot (see Modules\PaymentGateways\Tests\Feature\Regression\ChargeForTwoProcessesOnePotTest): a real process, released by the barrier,
 * that sends dollars to a user from the pot of a kind the test registered, through ChargeRepoService::chargeFor in its own transaction.
 *
 *   php charge_for_pot_race_worker.php <potOwnerId> <actorId> <receiverId> <usd>   - prints DONE or EXC <exception class>
 */
$root = dirname(__DIR__, 4);
chdir($root);
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

[, $ownerId, $actorId, $receiverId, $usd] = $argv;

use Illuminate\Support\Facades\DB;
use Modules\Wallet\Support\DollarPots;

DollarPots::register(
    'qapot',
    fn (int $id): bool => DB::table('users_wallets')->where('user_id', $id)->lockForUpdate()->value('id') !== null,
    'payment_gateways',
    null,
    function (int $id): string {
                // a LOCKING read: a plain one reads the snapshot of the transaction, taken before this one waited for the lock
                $row = DB::table('users_wallets')->where('user_id', $id)->lockForUpdate()->first(['balance', 'cut_amount']);

                return bcsub((string) $row->balance, (string) $row->cut_amount, 2);
            },
    fn (int $id, string $usd) => DB::table('users_wallets')->where('user_id', $id)->update(['cut_amount' => DB::raw('cut_amount + ' . $usd)]),
);
$actor = App\Models\User::findOrFail((int) $actorId);
Illuminate\Support\Facades\Auth::login($actor);

Tests\Support\TwoProcessRace::arrive();

try {
    DB::beginTransaction();
    app(Modules\PaymentGateways\Services\ChargeRepoService::class)->chargeFor('qapot', (int) $ownerId, $actor, App\Models\User::findOrFail((int) $receiverId), $usd);
    DB::commit();
    echo "DONE\n";
} catch (Throwable $e) {
    while (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
    echo 'EXC ' . get_class($e) . ' ' . substr($e->getMessage(), 0, 120) . "\n";
}
