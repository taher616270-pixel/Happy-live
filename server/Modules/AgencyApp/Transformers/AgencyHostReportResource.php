<?php

namespace Modules\AgencyApp\Transformers;

use App\Helpers\Common;
use Illuminate\Http\Resources\Json\JsonResource;

class AgencyHostReportResource extends JsonResource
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
            'image'=>\App\Support\Avatar::of($this),
            'name' => $this->name,
//            'profile'=>new ProfileForAjancyResource(@$this->profile), // both
            // 'usd'=>@(double)$this->userSallary->agency_earning_usd??0, // both
            // Explicit (float): user_target_earnings.earning_usd is decimal(20,4) and the
            // UserTargetEarning model no longer casts it, so it now arrives as an exact
            // decimal string. This field has always been a JSON number for the
            // agency app — keep it one.
            'total_used'=>(float)($this->userSalary?->earning_usd??0), // both
//            'has_color_name'=>\App\Support\FeatureCalls::call('mall.has_in_pack', false, $this->id,18,true), // both
            'diamonds' => $this->month_diamond,
            'gender' => $this->gender,
        ];
    }
}
