<?php

namespace App\Listeners;

use App\Services\TransactionLeakGuard;
use Laravel\Octane\Events\RequestReceived;

/**
 * Pairs with
 * CloseLeakedTransactionsAfterOctaneRequest at RequestTerminated — see
 * TransactionLeakGuard's "BASELINE, NOT ZERO" docblock for why a baseline is
 * captured at all instead of always closing down to zero.
 */
class CaptureTransactionBaselineBeforeOctaneRequest
{
    public function handle(RequestReceived $event): void
    {
        TransactionLeakGuard::captureBaseline();
    }
}
