<?php

declare(strict_types=1);

namespace Modules\Targets\Tests\Feature\Agencies;

use Modules\AgencyApp\Tests\Feature\Agencies\AddonInstallRemoveTrial;

/** The targets add-on installs, opens, removes and installs again on an empty server (see AddonInstallRemoveTrial). */
final class TargetsInstallRemoveTest extends AddonInstallRemoveTrial
{
    protected function slug(): string
    {
        return 'targets';
    }

    protected function module(): string
    {
        return 'Targets';
    }

    protected function tables(): array
    {
        return ['unit_target_accruals', 'unit_target_counters', 'unit_target_diamond_offsets', 'unit_target_payouts', 'unit_target_policies', 'unit_target_returned_carries', 'unit_target_system_changes'];
    }
}
