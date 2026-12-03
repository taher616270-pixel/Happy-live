<?php

namespace Modules\Wallet\Services\Charges;

use Modules\Wallet\Enum\UserTypeEnum;
use Modules\Wallet\Entities\Charge;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * Read-only. Unions `charges` rows with the rows of every registered
 * CoinMovementSource (the shipping agency layer's
 * `shipping_admin_transactions` are one: country -> charge agency (and the old
 * position's rows) never write to `charges`, see the shipping agency coins
 * engine of the payment gateways feature) into one chronological
 * coin-movement feed.
 *
 * Never writes, never moves money, never used by any write path.
 */
final class CoinMovementQuery
{
    /**
     * Safety cap per source: this is a portal report, not an export. Type/date
     * filtering happens in PHP after the label is computed (the label depends
     * on more than one column), so it is applied after this cap — a very wide,
     * unfiltered scope with more than this many rows on one side can undercount
     * until a date filter narrows it. Acceptable for a first cut; revisit with
     * a real export path if a portal ever needs to see past this many rows.
     */
    public const MAX_ROWS_PER_SOURCE = 5000;

    public function paginate(CoinMovementScope $scope, array $filters, int $page, int $perPage = 20): LengthAwarePaginator
    {
        $movements = $this->fetch($scope, $filters);
        $page = max(1, $page);

        return new LengthAwarePaginator(
            $movements->slice(($page - 1) * $perPage, $perPage)->values(),
            $movements->count(),
            $perPage,
            $page,
            ['path' => request()->url(), 'query' => request()->query()]
        );
    }

    /** @return Collection<int, CoinMovement> newest first */
    public function fetch(CoinMovementScope $scope, array $filters = []): Collection
    {
        if ($scope->isEmpty()) {
            return collect();
        }

        $movements = $this->chargeMovements($scope, $filters);

        foreach (CoinMovementSources::all() as $source) {
            $movements = $movements->merge($source->fetch($scope, $filters));
        }

        return $movements
            ->sortByDesc(fn (CoinMovement $m) => $m->occurredAt)
            ->values();
    }

    private function chargeMovements(CoinMovementScope $scope, array $filters): Collection
    {
        if ($scope->adminIds === [] && $scope->countryIds === [] && $scope->regionEntityIds === [] && $scope->countryEntityIds === []) {
            return collect();
        }

        $query = Charge::query();

        $query->where(function (Builder $q) use ($scope) {
            $entityTypes = [UserTypeEnum::REGION, UserTypeEnum::SUB_REGION, UserTypeEnum::COUNTRY, UserTypeEnum::SUB_COUNTRY];

            // 1) Own-team outgoing rows — the exact predicate the region/country
            // wallet grids already use (ChargePortalTrait's siblings).
            if ($scope->adminIds !== []) {
                $q->orWhere(function (Builder $q) use ($scope, $entityTypes) {
                    $q->whereIn('charger_type', $entityTypes)->whereIn('charger_id', $scope->adminIds);
                });
            }

            // 2) Entity-ledger rows addressed TO one of our own entities (admin
            // top-up, or a region's transfer landing on a country) — the
            // incoming leg the pre-existing wallet grids never showed
            // (verified gap).
            if ($scope->regionEntityIds !== []) {
                $q->orWhere(function (Builder $q) use ($scope) {
                    $q->where('amount_type', \Modules\Wallet\Entities\Charge::ENTITY_LEDGER)
                        ->where('user_type', UserTypeEnum::REGION)
                        ->whereIn('user_id', $scope->regionEntityIds);
                });
            }
            if ($scope->countryEntityIds !== []) {
                $q->orWhere(function (Builder $q) use ($scope) {
                    $q->where('amount_type', \Modules\Wallet\Entities\Charge::ENTITY_LEDGER)
                        ->where('user_type', UserTypeEnum::COUNTRY)
                        ->whereIn('user_id', $scope->countryEntityIds);
                });
            }

            // 3) Territory rows: agency / host_agency / user / bd counterpart
            // resolved by their OWN country_id. ShippingAgency and the host
            // Agency model share the same `agencies` table/column (see
            // RegionAccount::agencies()), so one sub-select covers both
            // 'agency' and 'host_agency' charger/user types.
            if ($scope->countryIds !== []) {
                // the agencies of the scope's countries are the agencies feature's to name; without it no row belongs to an agency
                $agenciesOfScope = function ($sub) use ($scope) {
                    if (! \App\Support\FeatureCalls::has('agency.in_countries')) {
                        $sub->select('id')->from('users')->whereRaw('1 = 0');

                        return;
                    }
                    \App\Support\FeatureCalls::call('agency.in_countries', null, $sub, $scope->countryIds);
                };
                $q->orWhere(function (Builder $q) use ($agenciesOfScope) {
                    $q->whereIn('charger_type', ['agency', 'host_agency'])
                        ->whereIn('charger_id', $agenciesOfScope);
                })->orWhere(function (Builder $q) use ($agenciesOfScope) {
                    $q->whereIn('user_type', ['agency', 'host_agency'])
                        ->whereIn('user_id', $agenciesOfScope);
                })->orWhere(function (Builder $q) use ($scope) {
                    $q->where('charger_type', 'user')
                        ->whereIn('charger_id', function ($sub) use ($scope) {
                            $sub->select('id')->from('users')->whereIn('country_id', $scope->countryIds);
                        });
                })->orWhere(function (Builder $q) use ($scope) {
                    $q->where('user_type', 'user')
                        ->whereIn('user_id', function ($sub) use ($scope) {
                            $sub->select('id')->from('users')->whereIn('country_id', $scope->countryIds);
                        });
                })->orWhere(function (Builder $q) use ($scope) {
                    $q->where('charger_type', 'bd')
                        ->whereIn('charger_id', function ($sub) use ($scope) {
                            $sub->select('id')->from('admin_users')->where('type', 'bd')->whereIn('country_id', $scope->countryIds);
                        });
                });
            }
        });

        self::applyDateFilter($query, $filters);

        $movements = $query->orderByDesc('id')
            ->limit(self::MAX_ROWS_PER_SOURCE)
            ->get()
            ->map(fn (Charge $charge) => CoinMovement::fromCharge($charge))
            ->filter();

        return self::applyTypeFilter($movements, $filters);
    }

    public static function applyDateFilter($query, array $filters): void
    {
        if (!empty($filters['from'])) {
            $query->whereDate('created_at', '>=', $filters['from']);
        }
        if (!empty($filters['to'])) {
            $query->whereDate('created_at', '<=', $filters['to']);
        }
    }

    /**
     * Returns a plain base Collection regardless of what was passed in.
     * $movements here still carries Eloquent\Collection's class (map()/filter()
     * on an Eloquent Collection stay Eloquent even once the items are
     * CoinMovement DTOs, not Models), and Eloquent\Collection::merge() calls
     * ->getKey() on every item. Both callers go through this one exit point,
     * so casting here is enough to make the later merge() in fetch() safe.
     */
    public static function applyTypeFilter(Collection $movements, array $filters): Collection
    {
        $filtered = empty($filters['type'])
            ? $movements
            : $movements->filter(fn (CoinMovement $m) => $m->type === $filters['type']);

        return collect($filtered->values()->all());
    }
}
