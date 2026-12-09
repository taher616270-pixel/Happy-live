<?php

namespace Modules\AgencyApp\Transformers;

use App\Helpers\Common;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Auth;

class DollarChargeAgencyResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $receiver =   \Modules\Wallet\Services\Charges\ChargePartyPresenter::getReceiverInfo($this);


        $sender =   \Modules\Wallet\Services\Charges\ChargePartyPresenter::getChargerInfo($this);
        $is_sender = $sender['id'] == Auth::user()->id;
        $hasColor = \App\Support\FeatureCalls::call('mall.has_in_pack', false, $receiver['id'], 18, true);

        return [
            'id'         => $receiver['id'],
            'uid'       => $receiver['uid'],
            'image'      => $receiver['image'] ?? '',
            'name'       => $receiver['name'] ?? '',
            'date'       => $this->created_at ?? '',
            'totalUsed'  => (int) ($this->usd ?? 0),
            'coins'      => $this->amount ?? 0,
            'is_sender'      => $is_sender ?? 0,
            'colored_name' => (fn($c) => is_string($c) ? $c : '')($hasColor ? \App\Support\FeatureCalls::call('vip.card', '', 'ware', $receiver['id'], ['type' => 18, 'item' => 'color', 'isLatest' => false]) : null),



        ];
    }
}
