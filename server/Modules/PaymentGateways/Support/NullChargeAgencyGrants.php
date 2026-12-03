<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Support;

use Modules\PaymentGateways\Contracts\ChargeAgencyGrants;

/** No charge agency add-on: nobody is a charge agent, and a grant is refused rather than lost. */
final class NullChargeAgencyGrants implements ChargeAgencyGrants
{
    public function isGranted(int $agencyId): bool
    {
        return false;
    }

    public function grantedIds(): array
    {
        return [];
    }

    public function grant(int $agencyId): void
    {
        throw new \LogicException('the charge agency add-on is not installed: the right to charge cannot be granted');
    }

    public function revoke(int $agencyId): void
    {
    }
}
