<?php

namespace Modules\PaymentGateways\Observers;


use Modules\PaymentGateways\Entities\ShippingAgency;
use App\Models\User;
use App\Support\FeatureCalls;

class ShippingAgencyObserver
{
    /**
     * Handle the Agency "created" event.
     *
     * @return void
     */
    public function created(ShippingAgency $agency)
    {
        $user = User::find($agency->app_owner_id);
        if ($user) FeatureCalls::call('milestones.grant', null, $user, 'charge-agency-owner');
        info('create charge-agency-owner milestone');
    }

    /**
     * Handle the Agency "updated" event.
     *
     * @return void
     */
    public function updated(ShippingAgency $agency)
    {
        if (!$agency->wasChanged('app_owner_id')) {
            return;
        }

        $originalOwnerId = $agency->getOriginal('app_owner_id');
        $newOwnerId = $agency->app_owner_id;

        if ($originalOwnerId) {
            $oldOwner = User::find($originalOwnerId);
            if ($oldOwner) {
                FeatureCalls::call('milestones.revoke', null, $oldOwner, 'charge-agency-owner');
                info('remove charge-agency-owner milestone from old owner');
            }
        }

        if ($newOwnerId) {
            $newUser = User::find($newOwnerId);
            if ($newUser) {
                FeatureCalls::call('milestones.grant', null, $newUser, 'charge-agency-owner');
                info('grant charge-agency-owner milestone to new owner');
            }
        }
    }

    /**
     * Handle the Agency "deleted" event.
     *
     * @return void
     */
    public function deleted(ShippingAgency $agency)
    {
        $user = User::find($agency->app_owner_id);
        if ($user) FeatureCalls::call('milestones.revoke', null, $user, 'charge-agency-owner');
        info('delete charge-agency-owner milestone');
    }
}
