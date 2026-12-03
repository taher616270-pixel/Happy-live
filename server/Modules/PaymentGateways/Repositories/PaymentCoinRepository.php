<?php

namespace Modules\PaymentGateways\Repositories;

use App\Domain\Repositories\AbstractRepository;
use Modules\PaymentGateways\Entities\PaymentCoin;
use Modules\PaymentGateways\Services\GatewayRegistry;

class PaymentCoinRepository extends AbstractRepository
{

    public function __construct()
    {
        parent::__construct(new PaymentCoin());
    }

    public function index($type = 'user')
    {
        $paymentCoins = $this->model->with(['coinsV2' => function($query) {
            $query->withCount(['logs as usage_count' => function ($q) {
                $q->where('status', 1);
            }]);
        }])
        ->where('package_type', $type)
        ->where('status', true)
        ->get();

        // a gateway the app cannot use right now is not offered: one nobody installed (a removed gateway's row, or an add-on that is not here) has
        // nothing behind its tap, Stripe without a usable key would be offered and then fail on tap, and one whose add-on switch is closed
        // takes no new purchase. The row stays in the table (reports still name it); it just is not sold.
        $gateways = app(GatewayRegistry::class);
        $paymentCoins = $paymentCoins->filter(function ($gateway) use ($gateways) {
            $driver = $gateways->find($gateway->type);

            return $driver !== null && $gateways->open($gateway->type) !== null && $driver->offered();
        })->values();

        // a users' gateway with no open package has nothing to buy in it: it is not offered (owner decision: a gateway opens only with packages)
        if ($type === 'user') {
            $paymentCoins = $paymentCoins->filter(fn ($gateway) => $gateway->coinsV2->isNotEmpty())->values();
        }

        $paymentCoins->each(function ($gateway) {
            $coins = $gateway->coinsV2;

            $mostUsedCoinId = $coins->sortByDesc('usage_count')->first()?->id;

            $coins->transform(function ($coin) use ($mostUsedCoinId) {
                $coin->most_used = $coin->id === $mostUsedCoinId;
                return $coin;
            });
        });

        return $paymentCoins;
    }

}
