<?php

namespace Modules\AgencyApp\Transformers\Api\V1;

use Modules\AgencyApp\Entities\AgencyUserJob;
use Modules\AgencyApp\Traits\AuthorizesAgencyAccess;
use Illuminate\Http\Resources\Json\JsonResource;

class AgencyDetailsResource extends JsonResource
{
    use AuthorizesAgencyAccess;

    /**
     * Pre-computed gift aggregation data injected by the controller.
     * Shape: ['stars' => Collection, 'heroes' => Collection, 'admins' => Collection]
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
        $user = $request->user();

        // agencyUserJob is unscoped: it returns the viewer's job row in ANY
        // agency, so an admin of agency X looking at agency Y was told
        // status 1 ("you are an admin here") and the app unlocked the
        // management actions on someone else's agency.
        $adminUser = $user
            ? AgencyUserJob::where('user_id', $user->id)
                ->where('agency_id', $this->id)
                ->exists()
            : false;

        $giftLog     = $this->giftData['stars']  ?? collect();
        $heroGiftLog = $this->giftData['heroes'] ?? collect();
        $admin       = $this->giftData['admins'] ?? collect();

        return [
            'id'               => $this->id ?: 0,
            'name'             => $this->name ?: '',
            'img'              => $this->img ?: '',
            'bio'              => $this->contents,
            // An agency can legitimately have no owner (owner withdrew; the
            // seat stays vacant until an admin assigns someone). $this->owner
            // is then null, and MyDataForAgencyResource calls methods on the
            // wrapped model (e.g. getMonthlyDiamondReceivedForAgency()), which
            // is a fatal error on null — so it must never wrap a null owner.
            'owner'            => $this->owner ? new MyDataForAgencyResource($this->owner) : [
                'id'         => 0,
                'uid'       => '',
                'target_usd' => 0,
                'name'       => '',
                'profile'    => ['image' => ''],
            ],
            'user_agency_status' => $this->app_owner_id == $user->id ? 2 : ($adminUser ? 1 : 3),
            'admins'             => AdminsAgencyResource::collection($admin),
            'star'               => app(\Modules\Gifts\Support\Gifts\GiftPresenter::class)->receivers($giftLog),
            'heroes'             => app(\Modules\Gifts\Support\Gifts\GiftPresenter::class)->senders($heroGiftLog),
            $this->mergeWhen($this->canViewWallet($user), [
                'wallet_balance' => round((float) $this->salary, 2),
            ]),
        ];
    }

    /**
     * The agency's dollar wallet balance is money the owner can withdraw, so
     * it is exposed only to whoever can act on it: the app admin, the agency
     * owner, or a delegated requestManger — never a plain member. Same
     * authorization rule as canAccessAgency() in AgencyAppController.
     *
     * A shipping agency (type=2) has no dollar wallet at all (its balance is
     * coins), so the field is never returned for it — not even as zero.
     */
    private function canViewWallet($user): bool
    {
        if ((int) $this->type !== 1) return false;

        return $this->managesAgency($user, $this->id);
    }
}
