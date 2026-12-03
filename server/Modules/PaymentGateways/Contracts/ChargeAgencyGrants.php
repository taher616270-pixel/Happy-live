<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Contracts;

/**
 * Who is a CHARGE AGENT: the shipping agencies that were granted the right to sell coins (the charge agency add-on of the payment gateways
 * keeps the grants, the charge_agencies table). The agencies screens, the exports and the verified-charge check ask it by agency id and
 * never name that table or its model. With no add-on Modules\PaymentGateways\Support\NullChargeAgencyGrants answers: nobody is a charge agent.
 */
interface ChargeAgencyGrants
{
    public function isGranted(int $agencyId): bool;

    /** @return list<int> every agency id that holds the grant (a short list: read it once per screen, not once per row) */
    public function grantedIds(): array;

    /** grants the right (idempotent); FAILS CLOSED without the add-on: a grant is never silently dropped */
    public function grant(int $agencyId): void;

    /** takes the right back (idempotent); without the add-on nobody holds it, so there is nothing to take */
    public function revoke(int $agencyId): void;
}
