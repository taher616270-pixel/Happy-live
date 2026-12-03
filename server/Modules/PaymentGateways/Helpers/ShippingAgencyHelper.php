<?php

namespace Modules\PaymentGateways\Helpers;

use Modules\PaymentGateways\Entities\ShippingAgency;

class ShippingAgencyHelper
{
    public static function search($id)
    {
        return ShippingAgency::find($id) ?? 0;
    }

    /**
     * A frozen CHARGE agency (type 2) locks its owner and its manager (the manager seat mirrors the owner), and nobody else (owner decision 2026-11-13): a host
     * or a user whose own agency is a frozen HOST agency, or who is only a member of an agency, keeps charging and sending. A frozen host agency is judged where
     * its owner acts for it (chargeDollarForOwner), not here.
     */
    public static function assertOwnerNotFrozen(\App\Models\User $user): void
    {
        if (self::ownerIsFrozen($user)) {
            throw new \Exception(__('paymentgateways::api_responses.frozen_agency_by_admin'));
        }
    }

    /** the owner (or manager seat) of a frozen charge agency: type 2 and not deleted, which the ShippingAgency query already holds */
    public static function ownerIsFrozen(\App\Models\User $user): bool
    {
        return ShippingAgency::query()
            ->where(fn ($q) => $q->where('app_owner_id', $user->id)->orWhere('agency_manger_id', $user->id))
            ->where('is_frozen', 1)
            ->exists();
    }

    public static function minWithdrawShipping(): ?int
    {
        $value = \App\Services\SettingsService::getSettingValue('min_withdraw_shipping');

        return $value === null || $value === '' || ! is_numeric($value) ? null : max(0, (int) $value);
    }
}
