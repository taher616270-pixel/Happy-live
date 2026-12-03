<?php

namespace Modules\PaymentGateways\Helpers;

use Modules\PaymentGateways\Entities\ShippingAgency;

/**
 * Server-side, fail-closed scope check for the coin chain's last step:
 *
 *     Country  ->  Charge Agency
 *
 * Returns the in-scope target model or null. Callers MUST treat null as "forbidden" and abort the money move; never fall back to an
 * unscoped lookup. The resolution is keyed off the AUTHENTICATED country account passed in by the caller; nothing here is read from
 * the request.
 */
class ShippingScopeHelper
{
    /**
     * A country account may sell to a shipping agency only when the agency is a shipping agency (type=2, enforced by the ShippingAgency
     * model scope) that sits in the same country. Fail-closed on a missing country or a mismatch.
     */
    public static function sellableAgency(object $countryAccount, $agencyId): ?ShippingAgency
    {
        $countryId = (int) $countryAccount->country_id;
        if ($countryId <= 0) {
            return null;
        }

        $agency = ShippingAgency::find($agencyId);
        if (!$agency) {
            return null;
        }

        if ((int) $agency->country_id !== $countryId) {
            return null;
        }

        return $agency;
    }
}
