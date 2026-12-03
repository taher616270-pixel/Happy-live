<?php

declare(strict_types=1);

namespace Modules\Wallet\Services\Charges;

use Illuminate\Support\Collection;

/**
 * A ledger besides `charges` that the unified coin-movement feed shows: a feature that moves coins through its own tables
 * registers one (CoinMovementSources::register) and the portal feed merges its rows with the charge rows, newest first, without
 * the base naming the feature's models. Read only: a source never writes and never moves money.
 *
 * fetch() applies the scope's territory rules to its own table, the date window (CoinMovementQuery::applyDateFilter), caps its
 * rows (CoinMovementQuery::MAX_ROWS_PER_SOURCE) and the type filter (CoinMovementQuery::applyTypeFilter), and answers a plain
 * base Collection of CoinMovement.
 */
interface CoinMovementSource
{
    /** @return Collection<int, CoinMovement> */
    public function fetch(CoinMovementScope $scope, array $filters): Collection;
}
