<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Services;

use Modules\PaymentGateways\Entities\ShippingAdminTransaction;
use Modules\Wallet\Services\Charges\CoinMovement;
use Modules\Wallet\Services\Charges\CoinMovementQuery;
use Modules\Wallet\Services\Charges\CoinMovementScope;
use Modules\Wallet\Services\Charges\CoinMovementSource;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The country -> charge agency sales (`shipping_admin_transactions`) in the coin-movement feed: they never write to `charges` (see
 * ShippingAgencyCoinsEngine). The rows of the cancelled position between country and agency (types FUND_* and CHARGE_*) stay in the
 * table and are still listed. It used to be a branch of CoinMovementQuery; same predicate, same cap, same rows.
 */
final class ShippingCoinMovements implements CoinMovementSource
{
    public function fetch(CoinMovementScope $scope, array $filters): Collection
    {
        if ($scope->adminIds === [] && $scope->countryIds === []) {
            return collect();
        }

        // Only the OUT leg of each operation_key pair: SALE_OUT/FUND_OUT/CHARGE_OUT and
        // their SALE_IN/FUND_IN/CHARGE_IN twin describe the same single movement (see
        // ShippingAdminTransaction docblock), and both legs carry the same
        // sender/receiver — picking one avoids showing every transfer twice.
        $query = ShippingAdminTransaction::query()
            ->whereIn('type', [ShippingAdminTransaction::SALE_OUT, ShippingAdminTransaction::FUND_OUT, ShippingAdminTransaction::CHARGE_OUT]);

        $query->where(function (Builder $q) use ($scope) {
            if ($scope->adminIds !== []) {
                $q->orWhereIn('sender_id', $scope->adminIds);
            }

            if ($scope->countryIds !== []) {
                // SALE_OUT and CHARGE_OUT only: their country_id is the real country
                // of the sale / of the agency (ShippingAgencyCoinsEngine::sellToAgency,
                // and the old chargeAgency of the cancelled position). FUND_OUT's
                // country_id is the RECEIVING shipping super admin's own
                // country_id, not the funding country's — not reliable for
                // territory scoping, so it is deliberately excluded here; the
                // funding country's own FUND_OUT rows are already covered by
                // the sender_id branch above.
                $q->orWhere(function (Builder $q) use ($scope) {
                    $q->whereIn('type', [ShippingAdminTransaction::SALE_OUT, ShippingAdminTransaction::CHARGE_OUT])
                        ->whereIn('country_id', $scope->countryIds);
                });
            }
        });

        CoinMovementQuery::applyDateFilter($query, $filters);

        $movements = $query->orderByDesc('id')
            ->limit(CoinMovementQuery::MAX_ROWS_PER_SOURCE)
            ->get()
            ->map(fn (ShippingAdminTransaction $tx) => self::movement($tx));

        return CoinMovementQuery::applyTypeFilter($movements, $filters);
    }

    public static function movement(ShippingAdminTransaction $tx): CoinMovement
    {
        return new CoinMovement(
            source: 'shipping_admin_transaction',
            sourceId: (int) $tx->id,
            type: match ($tx->operation) {
                'sale' => 'country_to_shipping_agency',
                'fund' => 'country_to_shipping_admin', // history of the cancelled position
                default => 'shipping_admin_to_agency', // history of the cancelled position
            },
            fromLabel: $tx->sender_type . ' #' . $tx->sender_id,
            toLabel: $tx->receiver_type . ' #' . $tx->receiver_id,
            amount: (int) abs($tx->coins),
            occurredAt: $tx->created_at instanceof Carbon ? $tx->created_at : Carbon::parse($tx->created_at),
        );
    }
}
