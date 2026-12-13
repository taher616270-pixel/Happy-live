<?php

namespace Modules\AgencyApp\Transformers\Api\V1;

use App\Helpers\Common;
use Modules\AgencyApp\Entities\Agency;
use Illuminate\Http\Resources\Json\JsonResource;

class MyDataForAgencyNewResource extends JsonResource
{
    public $type;

    public function __construct($resource, $type = 'default')
    {
        parent::__construct($resource);
        $this->type = $type;
    }

    // Override the default collection method
    public static function collection($resources, $type = 'default')
    {
        return $resources->map(function ($resource) use ($type) {
            return new static($resource, $type);
        });
    }

    public function toArray($request)
    {
        $data = [
            'id' => @$this->user->id, // both

            'uid' => @$this->user->uid, // both
            // Agency-scoped, not personal — see MyDataForAgencyResource.
            'diamonds' => @$this->user->getMonthlyDiamondReceivedForAgency($this->user->agency_id) ?: 0,
            'phone' => @$this->user->phone ?? '',
            'country' => \App\Support\UserPayload::value($this, 'user_country_card', $this->user->country, null),
            'name' => @$this->user->name ?: '', // both
            // 'vip_level' => @$this->UserVip->level,
            'vip'=>@\App\Support\FeatureCalls::call('vip.card', new \stdClass(), 'card', $this->user->id), // refactor
            'level'=>\App\Support\FeatureCalls::call('levels.card', ['receiver_img' => '', 'sender_img' => ''], 'mini', @$this->user->id), // refactor

             'profile' => new ProfileForAjancyResource(@$this->user->profile), // both
            // 'has_color_name'=>\App\Support\FeatureCalls::call('mall.has_in_pack', false, $this->user->id,18,true),
            'status' => $this->status,
            'type' => $this->type,
        ];
        if ($this->status !=0){
            $operator_name='';
            if ($this->change_status_type == "app") {
                $operator_name = $this->userOperator?->name;
            }else{
                $operator_name = $this->admin?->name;
            }
            $data['operator'] = $operator_name;
            $data['date'] = $this->updated_at;
        }

        return $data;
    }
}
