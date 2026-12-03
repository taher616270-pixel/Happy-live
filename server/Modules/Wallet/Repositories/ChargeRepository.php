<?php

namespace Modules\Wallet\Repositories;

use App\Domain\Repositories\AbstractRepository;


use App\Helpers\Common;
use Modules\Wallet\Entities\Charge;
use Illuminate\Support\Facades\Auth;



class ChargeRepository extends AbstractRepository
{

    /**
     * @param Model $model
     */
    public function __construct()
    {
        parent::__construct(new Charge());
    }

    // public function create($data)
    // {
    //     return   $this->model->query()->create([
    //         'charger_id' => $data['userId'],
    //         'charger_type' => $data['chargeType'],
    //         'user_id' => $data['receiverId'],
    //         'user_type' => $data['type'],
    //         'amount' => $data['amount'],
    //         'amount_type' => $data['amountType'],
    //         'is_used_transferred' => $data['isTransferred'] ?? false,
    //         'usd' => $data['amount'],
    //         'balance_before' => $data['balance_before'],
    //     ]);
    // }


    public function getChargeHistory($type)
    {
        return $this->model->query()->with([
            'sender'      => function ($query) {
                $query->withoutProfileAppends();
            }, 'receiver' => function ($query) {
                $query->withoutProfileAppends();
            }
        ])->where('charger_type', $type)
        
        ->with(\Modules\Wallet\Services\Charges\ChargePartyPresenter::chargerRelationsQuery());
    }
    

}

