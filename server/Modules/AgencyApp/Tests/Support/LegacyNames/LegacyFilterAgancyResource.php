<?php

namespace Modules\AgencyApp\Tests\Support\LegacyNames;

use Carbon\Carbon;
use Modules\AgencyApp\Transformers\Api\V1\AgencyMemberResource;
use App\Models\User;
use App\Helpers\Common;
use Modules\Gifts\Entities\GiftLog;
use Modules\Mall\Support\UserPackHelper;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\AgencyApp\Transformers\Api\V1\AdminsAgencyResource;
use Modules\AgencyApp\Transformers\Api\V1\AgencyJoinReqResource;
use Modules\Gifts\Http\Resources\ReceiverGiftLogResource;
use Modules\AgencyApp\Entities\AgencyJoinRequest;


/*
 * FROZEN COPY of FilterAgancyResource exactly as it was on main before #458 (the internal money names were corrected).
 * It exists only so InternalMoneyNamesParityTest can run the OLD code and the NEW code over the same
 * rows and demand identical output. Do not "improve" it, and do not use it from application code.
 */

class LegacyFilterAgancyResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
        $type = '';
        // if (($this->Shipping_agency == 1) && ($this->Host_agency == 1)) {
        //     $type = 'hosts and shipping';
        // } elseif (($this->Shipping_agency == 0) && ($this->Host_agency == 1)) {
        //     $type = 'hosts';
        // } elseif (($this->Shipping_agency == 1) && ($this->Host_agency == 0)) {
        //     $type = 'shipping';
        // }
        if ($this->type == 1) {
            $type = 'hosts ';
        } elseif ($this->type == 2) {
            $type = 'shipping';
        }

        $giftLog = $this->giftLogs->filter(fn($log) => $log->receiver)->groupBy('receiver_id')
            ->map(function ($logs) {
                return [
                    'receiver' => $logs->first()->receiver,
                    'exp' => $logs->sum('giftPrice')
                ];
            })
            ->sortByDesc('exp')
            ->take(5)
            ->values();

        return [
            'id' => $this->id,
            'name' => @$this->name,
            'image' => @$this->img,
            'total_members' => $this->members->count(),
            'members' => AgencyMemberResource::collection($this->members),
            'agency_type' =>  $type,
            'is_join_request' => $this->joinRequests->where('user_id', request()->user()->id)->isNotEmpty(),
            'owner' => [
                'id' => $this->owner->id ?? 0,
                'uid' => $this->owner->uid ?? '',
                'name' => @$this->owner->name ?? '',
                'image' => @$this->owner->profile?->avatar ?? '',
                'frame' => UserPackHelper::getFrameImage($this->owner),
                'frame_type' => UserPackHelper::getFrameType($this->owner),
            ],
            'admins' => AdminsAgencyResource::collection($this->admins),
            'star' => ReceiverGiftLogResource::collection($giftLog),
            'bio'               => $this->contents,
        ];
    }
}
