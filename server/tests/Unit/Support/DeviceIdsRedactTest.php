<?php

namespace Tests\Unit\Support;

use App\Support\DeviceIds;
use Tests\TestCase;

/**
 * Finding 2: `AuthService::devicesTokenHistory()`/`guardNewAccountDevice()`
 * used to log the FULL device_token on every limit-reached refusal. Anyone who
 * could read that log (a leaked log line, a support screen) could replay the
 * value as X-Device-Token and poison a victim's device: fill her device's
 * account-limit slots, or ride her device ban.
 *
 * AuthService no longer logs the raw value at all (it logs counts/booleans),
 * and the one remaining raw log line this card found - AccountHelper's
 * exception path - now goes through this helper. Asserted directly because
 * that log line only fires on a DB exception, which is not something a
 * feature test can reliably force through the real HTTP route.
 */
class DeviceIdsRedactTest extends TestCase
{
    public function test_only_the_last_four_characters_survive(): void
    {
        $this->assertSame('...c9d0', DeviceIds::redact('c3d4e5f6a7b8c9d0'));
    }

}
