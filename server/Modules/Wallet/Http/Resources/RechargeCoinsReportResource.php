<?php

namespace Modules\Wallet\Http\Resources;

use Carbon\Carbon;
use App\Helpers\Common;
use Illuminate\Http\Resources\Json\JsonResource;

class RechargeCoinsReportResource extends JsonResource
{
    public function toArray($request)
    {
        $paymentCoins = \App\Support\FeatureCalls::call('payments.coin_package_types', ['types' => [], 'titles' => []])['titles'] ?? [];

        // a method with no title shows its raw name, never a gateway it did not use
        $method = $paymentCoins[$this->method] ?? $this->method;

        $user = auth()->user();
        return [
            'id'          => $this->user_id,
            'uid'          => $user->uid,
            'diamonds'    => numToStringNew($this->obtained_coins),
            'operation_no' => $this->trx,
            'created_at'  => Carbon::parse(@$this->created_at)->format('Y-m-d h:i:s A'),
            'type' => $method,
            'coins' => numToStringNew($this->obtained_coins)
        ];
    }
}
