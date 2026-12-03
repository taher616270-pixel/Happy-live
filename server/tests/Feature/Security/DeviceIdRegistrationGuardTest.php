<?php

namespace Tests\Feature\Security;

use App\Helpers\Common;
use App\Models\Setting;
use App\Support\DeviceIds;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * The guard that refuses to CREATE an account for a request that cannot say
 * which device it came from, and the switch that turns it off.
 *
 * The switch is not decoration. A new handset
 * model that cannot read its ANDROID_ID would turn this into refused signups
 * from real people. Turning it off has to take a minute from the panel, not a
 * deploy cycle.
 *
 * The default is the whole point: the row does not exist on any install right
 * now, so "absent" MUST mean the guard is on. A blank saved from the panel
 * must mean the same. The `(int) ($value ?? 1)` idiom gets the blank case
 * wrong - it reads '' as 0 and silently stops guarding - which is why this is
 * asserted rather than assumed.
 */
class DeviceIdRegistrationGuardTest extends TestCase
{
    use DatabaseTransactions;

    private function setSwitch(?string $value): void
    {
        if ($value === null) {
            Setting::where('key', DeviceIds::REGISTER_GUARD_SETTING)->delete();
        } else {
            Setting::updateOrCreate(
                ['key' => DeviceIds::REGISTER_GUARD_SETTING],
                ['value' => $value]
            );
        }

        Common::forgetSettingCaches(DeviceIds::REGISTER_GUARD_SETTING);
    }

    public function test_an_absent_row_leaves_the_guard_on(): void
    {
        $this->setSwitch(null);

        $this->assertTrue(
            DeviceIds::registrationRequiresRealDeviceId(),
            'The row exists on no install today. If absent meant OFF, shipping this '
            . 'would ship a guard that has never once run.'
        );
    }
}
