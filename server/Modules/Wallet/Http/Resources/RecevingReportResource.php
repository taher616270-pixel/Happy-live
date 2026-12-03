<?php

namespace Modules\Wallet\Http\Resources;
use App\Helpers\StorageHelper;

use Carbon\Carbon;
use App\Helpers\Common;
use Illuminate\Http\Resources\Json\JsonResource;

class RecevingReportResource extends JsonResource
{

    public function toArray($request)
    {
        $user = auth()->user();
        // if ($this->charger_type == 'dash') {
        //     $name = $this->admin->name ?? '';
        //     $image = $this->admin->avatar ?? '';
        //     $uid = $this->sender->uid ?? '';
        // } elseif($this->charger_type == 'agency') {
        //     $name = $this->senderAll->name ?? '';
        //     $image = $this->senderAll->img ?? '';
        //     $uid = $this->senderAll->id ?? '';
        // } else {
        //     $name = $this->sender->name ?? '';
        //     $image = \App\Support\Avatar::of($this->sender) ?? '';
        //     $uid = $this->sender->uid ?? '';
        // }
        $charger = \Modules\Wallet\Services\Charges\ChargePartyPresenter::getChargerInfo($this);
        $value = \App\Support\FeatureCalls::call('vip.card', null, 'wareV2', $charger['id'], ['type' => 18, 'item' => 'color', 'isLatest' => false]);
        return [
            'id'            => $this->user_id,
            'uid'          => $charger['uid'],
            'diamonds'      => numToStringNew($this->amount),
            'operation_no'  => (int)$this->id,
            'created_at'    => Carbon::parse($this->created_at)->format('Y-m-d h:i:s A'),
            'name'          => $charger['name'] ?? '',
            'image'         => $charger['image'] ?? '',
             'color_name' => is_string($value) ? $value :  '',


        ];
    }
}
