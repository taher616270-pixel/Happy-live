<?php

namespace Modules\AgencyApp\Services;

use Modules\AgencyApp\Repositories\Eloquent\ExchangeLogRepository;
use Modules\AgencyApp\Repositories\Eloquent\ExchangeRepository;



class ExchangeService
{
    public function __construct(
        private  readonly ExchangeRepository $exchangeRepository,
        private readonly ExchangeLogRepository $exchangeLogRepository
    ) {}


    /** The fixed packages are retired (the old shape is removed): nothing is offered; the screen converts any amount at the wallet's price. */
    public function index($type)
    {
        return [];
    }

    /** The old screen's "coins per 100 diamonds" read from the wallet's price (diamonds per coin); 0 while no price is set. */
    public function exchangeSetting()
    {
        $rate = \Modules\Wallet\Support\UserDiamondRate::perCoin();

        return $rate === null ? 0 : (int) round(100 / $rate);
    }

    /**
     * The `updated` model event's cache busting, which the raw statement in
     * settle() does not fire. Both keys carry the coin balance the redemption
     * just moved, so a skipped forget serves a stale balance for 10 minutes
     * (UserController.php:1711). Called after the transaction commits, never
     * inside it.
     */
    private function forgetUserCaches(int $userId, $agencyId): void
    {
        \Cache::forget("data_user_{$userId}");

        if (!empty($agencyId)) {
            \App\Support\FeatureCalls::call('agency.clear_cache', null, $agencyId);
        }
    }

    /** A package purchase no longer exists: the package list is empty, so any id is unknown. */
    public function create($user, $exchangeId)
    {
        throw new \Exception('not found');
    }

    /**
     * The retired exchange door (uris kept for the published apps): the conversion is the wallet's, at the wallet's one price and into the
     * wallet's ledger. `$exValue` is the coins the old screen computed; a price that does not give exactly them is refused, never converted
     * at another number. A request of the old shape has no idempotency key, so each one is its own attempt.
     */
    public function createExchange($user, $diamonds, $exValue)
    {
        if (!is_numeric($diamonds) || (int) $diamonds != $diamonds || (int) $diamonds <= 0) throw new \Exception('invalid diamonds amount');
        $diamonds = (int) $diamonds;
        $rate = \Modules\Wallet\Support\UserDiamondRate::perCoin();
        if ($rate === null) throw new \Exception('not found');
        $quote = \Modules\Wallet\Support\UserDiamondRate::quote($diamonds, $rate);
        if ($quote['coins'] < 1) throw new \Exception(__('minimum exchange is :min diamonds', ['min' => $rate]));
        if ((int) $exValue != $quote['coins']) throw new \Exception(__('calculus not true'));

        $result = app(\Modules\Wallet\Services\Diamonds\UserDiamondExchange::class)->exchange((int) $user->id, $diamonds, 'legacy-' . \Illuminate\Support\Str::random(24));
        switch ($result['status']) {
            case \Modules\Wallet\Services\Diamonds\UserDiamondExchange::OK:
                break;
            case \Modules\Wallet\Services\Diamonds\UserDiamondExchange::HOST:
                throw new \Exception(__('you are host you can not exchange diamonds'));
            case \Modules\Wallet\Services\Diamonds\UserDiamondExchange::COIN_CEILING:
                throw new \Modules\Wallet\Exceptions\BalanceCeilingExceeded(__('wallet::wallet.diamond_coin_ceiling'));
            case \Modules\Wallet\Services\Diamonds\UserDiamondExchange::INSUFFICIENT:
                throw new \Exception('balance low');
            default:
                throw new \Exception('not found');
        }

        $user->exchange_diamonds = $result['diamond_balance'];
        $user->coin_balance = $result['coin_balance'];
        $this->forgetUserCaches((int) $user->id, $user->agency_id ?? null);

        return true;
    }

    public function getExchangeLog($userId, $type)
    {
        return $this->exchangeLogRepository->getExchanges($userId, $type);
    }

    public function all($id, $perPage, $page)
    {
        return $this->exchangeRepository->all($id, $perPage, $page);
    }

    public function createDashboard($request)
    {

        $this->exchangeRepository->create($request->all());
        return true;
    }

    public function update($id, $request)
    {

        $this->exchangeRepository->update($request->all(), $id);
        return true;
    }

    public function delete($id)
    {

        $data = $this->exchangeRepository->findOrFail($id);
        $data->delete();
        return true;
    }

    public function show($id)
    {
        return $this->exchangeRepository->findOrFail($id);
    }
}
