<?php

namespace App\Listeners;

use App\Services\TransactionLeakGuard;
use Laravel\Octane\Events\RequestTerminated;

/**
 * Must run BEFORE
 * DisconnectIdleDbConnections in config/octane.php's RequestTerminated list:
 * disconnecting a connection drops its PDO handle and the next resolve()
 * starts a fresh one at transaction level 0, which would silently hide a
 * leak instead of rolling it back and logging it.
 */
class CloseLeakedTransactionsAfterOctaneRequest
{
    public function handle(RequestTerminated $event): void
    {
        TransactionLeakGuard::closeAnyOpenTransactions(
            'Octane request ' . $event->request->method() . ' ' . $event->request->path()
        );
    }
}
