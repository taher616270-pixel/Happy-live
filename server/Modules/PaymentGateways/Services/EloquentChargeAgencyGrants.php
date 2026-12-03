<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Services;

use Modules\PaymentGateways\Contracts\ChargeAgencyGrants;
use Modules\PaymentGateways\Entities\ChargeAgency;

/** The grants of the charge agency add-on, over the charge_agencies table. Keeps no state (a worker serves thousands of requests). */
final class EloquentChargeAgencyGrants implements ChargeAgencyGrants
{
    public function isGranted(int $agencyId): bool
    {
        return ChargeAgency::where('agency_id', $agencyId)->exists();
    }

    public function grantedIds(): array
    {
        return ChargeAgency::query()->pluck('agency_id')->map(fn ($id) => (int) $id)->all();
    }

    public function grant(int $agencyId): void
    {
        ChargeAgency::firstOrCreate(['agency_id' => $agencyId]);
    }

    public function revoke(int $agencyId): void
    {
        ChargeAgency::where('agency_id', $agencyId)->delete();
    }
}
