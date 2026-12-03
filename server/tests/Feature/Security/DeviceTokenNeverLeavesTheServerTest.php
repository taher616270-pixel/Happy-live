<?php

namespace Tests\Feature\Security;

use App\Models\User;
use PHPUnit\Framework\TestCase;

/**
 * backend#149: users.device_token is the device identity the app sends in X-Device-Token. It is also what account linking used to
 * trust, so it must never be served to anybody: not by a raw User row, and not by a resource or transformer.
 */
class DeviceTokenNeverLeavesTheServerTest extends TestCase
{
    public function test_a_user_row_never_serialises_its_device_token(): void
    {
        $this->assertContains('device_token', (new User())->getHidden());
        $u = (new User())->forceFill(['id' => 1, 'device_token' => 'secret-device']);
        $this->assertArrayNotHasKey('device_token', $u->toArray());
    }
}
