<?php

namespace Modules\Wallet\Http\Resources;

use Modules\Wallet\Enum\UserCoinLogType;
use Modules\Wallet\Support\CoinChargeReasons;
use Modules\Wallet\Support\CoinCreditReasons;
use Carbon\Carbon;
use Illuminate\Http\Resources\Json\JsonResource;

class UserCoinLogResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array
     */
    public function toArray($request)
    {
        // a row whose type is no longer a case (a retired source) is shown under the generic name, never dropped
        $type = UserCoinLogType::tryFrom($this->type);
        // a type a feature registered with its reason (credit or charge) is shown under the title the feature gave, while that feature is installed
        $registered = $type === null ? (CoinCreditReasons::titleOf((string) $this->type) ?? CoinChargeReasons::titleOf((string) $this->type)) : null;
        $amount = (int) $this->amount;

        return [
            'id'            => $this->id,
            'type'          => $this->type,
            'title'         => ($type === null ? $registered : CoinCreditReasons::titleOf($type->value)) ?? $type?->title() ?? __('wallet::wallet.general_title'),
            'sub_type'      => $this->sub_type,
            'item_name'     => $type === null && $registered === null ? __('wallet::wallet.general_title') : ($this->item_name === 'rewards' ? __('coin_log_item_rewards') : $this->item_name),
            'amount'        => $amount,
            'amount_before' => (float) $this->amount_before,
            'is_credit'     => $amount >= 0,
            'created_at'    => Carbon::parse($this->created_at)->format('Y/m/d H:i:s'),
        ];
    }
}
