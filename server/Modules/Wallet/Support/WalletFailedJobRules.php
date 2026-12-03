<?php

declare(strict_types=1);

namespace Modules\Wallet\Support;

use App\Support\FailedJobs\FailedJobRules;

/**
 * What the failed-jobs commands do with the wallet's own jobs: the coin-ledger and wallet-credit jobs' rows are the only record of money
 * (queue:prune-failed-keeping-records keeps them), and a replay of IncreaseDiamondJob pays twice (queue:retry refuses it). The wording is the
 * one the base carried; it is what the CRITICAL log line and the refusal say.
 */
final class WalletFailedJobRules
{
    public const OWNER = 'wallet';

    public static function register(): void
    {
        FailedJobRules::keep('Modules\\Wallet\\Jobs\\LogUserCoinProfit', 'still in failed_jobs - a coin ledger entry may be missing; replay with queue:retry <uuid> (idempotent on its dispatch-key claim in coin_log_dispatch_claims), never write the row by hand', self::OWNER);
        FailedJobRules::keep('Modules\\Wallet\\Jobs\\LogUserCumulativeCoinProfit', 'still in failed_jobs - a cumulative coin ledger entry may be missing or unmerged; replay with queue:retry <uuid> (idempotent on its dispatch-key claim in coin_log_dispatch_claims), never write the row by hand', self::OWNER);
    }
}
