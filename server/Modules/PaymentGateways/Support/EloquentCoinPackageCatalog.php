<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Support;

use Modules\PaymentGateways\Entities\PaymentCoin;
use Modules\PaymentGateways\Support\CoinPackageCatalog;
use Illuminate\Support\Collection;

/** PORT-P10: the coin-package catalog over payment_coins, bound by PaymentGatewaysServiceProvider. */
final class EloquentCoinPackageCatalog implements CoinPackageCatalog
{
    public function types(): array
    {
        return PaymentCoin::orderBy('type')->pluck('type')->toArray();
    }

    public function titles(): array
    {
        return PaymentCoin::orderBy('type')->pluck('title', 'type')->toArray();
    }

    public function gatewayRows(): Collection
    {
        return PaymentCoin::with('settings')->uniqueTypes()->get();
    }

    public function typeOf(int|string $id): ?string
    {
        return PaymentCoin::find($id)?->type;
    }

    public function setStatus(int|string $id, mixed $status): void
    {
        // a value that is not a single scalar (an array posted as the switch) is ignored, not a QueryException and a 500
        if (! is_scalar($status)) {
            return;
        }

        $coin = PaymentCoin::find($id);

        if ($coin === null) {
            return;
        }

        // the switch is a boolean column: a posted 'on' is 1, not the raw string (PDOException 1366); anything that is not a switch value changes nothing
        $open = filter_var($status, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        if ($open === null) {
            return;
        }

        // the settings page has already judged the keys of this save; the last guard is the one thing it cannot see: a gateway with no open package
        if ($open && (int) $coin->status !== 1 && GatewayActivation::needsPackages($coin) && GatewayActivation::openPackages((int) $coin->id) === 0) {
            return;
        }

        $coin->status = (int) $open;
        $coin->save();

        // counted again after the write: the last package may have gone between the check above and the write
        if ($open) {
            GatewayActivation::closeIfEmpty((int) $coin->id);
        }
    }
}
