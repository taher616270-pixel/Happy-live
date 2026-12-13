<?php

namespace Modules\AgencyApp\Tests\Support\LegacyNames;

use Modules\AgencyApp\Tests\Support\LegacyNames\LegacyAgencyMembership;

use App\Helpers\Common;
use Modules\AgencyApp\Transformers\Api\V1\ProfileForAjancyResource;
use Illuminate\Http\Resources\Json\JsonResource;


/*
 * FROZEN COPY of AgancyCurantMonthResource exactly as it was on main before #458 (the internal money names were corrected).
 * It exists only so InternalMoneyNamesParityTest can run the OLD code and the NEW code over the same
 * rows and demand identical output. Do not "improve" it, and do not use it from application code.
 */

class LegacyAgancyCurantMonthResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {

        $details = LegacyAgencyMembership::CurantUsdHistoryOwner($this->id, $this->month, $this->year);


        return [
            'id' => $this->id,
            'uid'=>@$this->uid, // both
            'diamonds' => $this->monthly_diamond_received,
            'name' => $this->name,
            'profile'=>new ProfileForAjancyResource(@$this->profile), // both
            // 'usd'=>@(double)$this->userSallary->agency_earning_usd??0, // both
            'total_used'=>$details??0, // both
            'has_color_name'=>\App\Support\FeatureCalls::call('mall.has_in_pack', false, $this->id,18,true), // both
            'id_image'             => @$this->specialId?->ware?->show_img ?? '',
            'special_id'          =>  @$this->specialId?->ware?->id ?? 0,





        ];
    }
}
