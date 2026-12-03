<?php

namespace Modules\Wallet\Admin\Concerns;

/**
 * The GET-param filter shape shared by every CoinMovementQuery-backed screen
 * the region/country wallet pages and the "شحنات التطبيق" ledgers.
 * Deliberately just data plumbing — no scope logic, so sharing it cannot
 * collapse a region/country predicate the way RegionCountryDedupTraitGuardTest
 * guards against.
 */
trait CoinMovementFilterTrait
{
    /** @return array{type: ?string, from: ?string, to: ?string} */
    private function movementFilters(): array
    {
        return [
            'type' => request('type') ?: null,
            'from' => request('from') ?: null,
            'to' => request('to') ?: null,
        ];
    }
}
