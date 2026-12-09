<?php

namespace Modules\AgencyApp\Transformers\Api\V1;

use App\Helpers\Common;
use Illuminate\Http\Resources\Json\JsonResource;

class AgencyCurrentMonthResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {

        $details = \Modules\AgencyApp\Services\Agencies\AgencyMembershipService::currentUsdHistoryOwner($this->id, $this->month, $this->year);


        return [
            'id' => $this->id,
            'uid'=>@$this->uid, // both
            'diamonds' => $this->monthly_diamond_received,
            'name' => $this->name,
            'profile'=>new ProfileForAjancyResource(@$this->profile), // both
            // 'usd'=>@(double)$this->userSallary->agency_earning_usd??0, // both
            'total_used'=>$details??0, // both
            'has_color_name'=>\App\Support\FeatureCalls::call('mall.has_in_pack', false, $this->id,18,true), // both
            ...\App\Support\UserIdFields::fields($this),





        ];
    }
}
