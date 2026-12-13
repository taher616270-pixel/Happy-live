<?php

namespace Modules\AgencyApp\Transformers\Api\V1;

use App\Helpers\Common;
use Modules\AgencyApp\Entities\Agency;
use Illuminate\Http\Resources\Json\JsonResource;

class MyDataForAgencyResource extends JsonResource
{

    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
        $hasColor = \App\Support\FeatureCalls::call('mall.has_in_pack', false, @$this->id, 18, true);

        $data = [
            'id' => @$this->id, // both
            'uid' => @$this->uid, // both
            // Agency-scoped, not personal: this card is shown inside one specific
            // agency's member/owner listing, so it must never leak diamonds
            // earned in a different agency.
            'diamonds' => @$this->getMonthlyDiamondReceivedForAgency($this->agency_id) ?: 0,
            'name' => @$this->name ?: '', // both
            'phone' => @$this->phone ?? '',
            'country' => \App\Support\UserPayload::value($this, 'user_country_card', $this->country, null),
            // 'vip_level' => @$this->UserVip->level,
            'vip' => @\App\Support\FeatureCalls::call('vip.card', new \stdClass(), 'card', $this->id), // refactor
            'level' => \App\Support\FeatureCalls::call('levels.card', ['receiver_img' => '', 'sender_img' => ''], 'mini', @$this->id), // refactor
            'profile' => new ProfileForAjancyResource(@$this->profile), // both
            'has_color_name' => false,
            'gender' => $this->gender,
            'colored_name' => (fn($c) => is_string($c) ? $c : '')($hasColor ? \App\Support\FeatureCalls::call('vip.card', '', 'ware', @$this->id, ['type' => 18, 'item' => 'color', 'isLatest' => false]) : null),

        ];

        return $data;
    }
}
