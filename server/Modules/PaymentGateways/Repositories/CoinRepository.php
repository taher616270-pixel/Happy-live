<?php

namespace Modules\PaymentGateways\Repositories;

use App\Domain\Repositories\AbstractRepository;
use Modules\PaymentGateways\Entities\Coin;

class CoinRepository extends AbstractRepository
{
    /**
     * @param Model $model
     */
    public function __construct()
    {
        parent::__construct(new Coin());
    }

    public function allCoins()
    {
        // a package switched off, and a package of a gateway that is closed, is not sold
        return $this->model->query()
            ->select('id', 'usd', 'coin')
            ->open()
            ->where(fn ($q) => $q->whereNull('payment_gateway_id')->orWhereHas('paymentCoin', fn ($g) => $g->where('status', 1)))
            ->get();
    }
    public function findById($coinId)
    {
        return $this->model->query()->find($coinId);
    }
}
