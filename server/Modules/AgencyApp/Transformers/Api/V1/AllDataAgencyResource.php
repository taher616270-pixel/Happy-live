<?php

namespace Modules\AgencyApp\Transformers\Api\V1;

use Illuminate\Support\Facades\Auth;
use Illuminate\Http\Resources\Json\JsonResource;

class AllDataAgencyResource extends JsonResource
{
    /**
     * Pre-computed gift aggregation data injected by the controller.
     * Shape: ['target' => float, 'stars' => Collection, 'heroes' => Collection]
     */
    private array $giftData;

    public function __construct($resource, array $giftData = [])
    {
        parent::__construct($resource);
        $this->giftData = $giftData;
    }

    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array
     */
    public function toArray($request)
    {
        $authUser = Auth::user();
        $owner    = @$authUser->ownAgency;
        $admin    = @$authUser->agencyUserJob;

        $isMemberOrOwner = $authUser && (
            (int) $authUser->agency_id === (int) $this->id
            || (int) $authUser->id === (int) $this->app_owner_id
            || \Modules\AgencyApp\Support\AgencyBdAccess::isBdOf($authUser, $this->id)
        );

        $type = '';
        if ($this->type == 1) {
            $type = 'hosts ';
        } elseif ($this->type == 2) {
            $type = 'shipping';
        }

        $result      = $isMemberOrOwner ? ($this->giftData['target'] ?? 0) : 0;
        $giftLog     = $this->giftData['stars']  ?? collect();
        $heroGiftLog = $this->giftData['heroes'] ?? collect();

        return [
            'id'                 => $this->id ?: 0,
            'target'             => $result ?: 0,
            'name'               => $this->name ?: '',
            'notice'             => $this->notice ?: '',
            'phone'              => $this->phone ?: 0,
            'img'                => $this->img ?: '',
            'agency_type'        => $type,
            'num_of_hosts'       => $this->members_count ?? 0,
            // An ownerless agency (owner withdrew, seat vacant) has a null
            // $this->owner. MyDataForAgencyResource calls methods on the
            // wrapped model, which is a fatal error on null.
            'owner'              => $this->owner ? new MyDataForAgencyResource($this->owner) : [
                'id'         => 0,
                'uid'       => '',
                'target_usd' => 0,
                'name'       => '',
                'profile'    => ['image' => ''],
            ],
            'user_agency_status' => $owner ? 2 : ($admin ? 1 : 3),
            'host_can_leave_agency' => \Modules\AgencyApp\Support\AgencyLeaveSettings::hostCanLeaveAgency(),
            'leave_window'       => \Modules\AgencyApp\Support\AgencyLeaveSettings::leaveWindow(),
            'admins'             => AdminsAgencyResource::collection($this->admins),
            'heroes'             => app(\Modules\Gifts\Support\Gifts\GiftPresenter::class)->receivers($giftLog),
            'star'               => app(\Modules\Gifts\Support\Gifts\GiftPresenter::class)->senders($heroGiftLog),
            'bio'                => $this->contents,
            // owner 11-16, appended: who takes a host out - self (the host leaves), owner (the agency owner removes him), admin (only the panel)
            'leave_mode'         => \Modules\AgencyApp\Support\AgencyLeaveSettings::mode(),
        ];
    }
}
