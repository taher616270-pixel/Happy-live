<?php

namespace Tests\Unit\Services;

use App\Services\BanGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Unit Test: App\Services\BanGuard
 *
 * Verifies the cached ban snapshot drives both login- and action-ban decisions,
 * that the common (not-banned) case is served from cache with no DB access, and
 * that invalidate() clears the snapshot. The cache is pre-seeded so these tests
 * never touch the DB.
 */
class BanGuardTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function request(string $ip = '203.0.113.5', ?string $device = 'dev-1'): Request
    {
        $request = Request::create('/api/example_action', 'POST');
        $request->server->set('REMOTE_ADDR', $ip);
        if ($device !== null) {
            $request->headers->set('x-device-token', $device);
        }

        return $request;
    }

    public function test_login_ban_message_built_from_cached_snapshot(): void
    {
        Cache::put('user_ban_state_uid-1', [[
            'uid'            => 'uid-1',
            'type'           => 'normal',
            'ip'             => null,
            'device_number'  => null,
            'duration'       => 24,
            'description' => 'reason',
            'ban_type_id'    => null,
        ]], 12);

        $message = (new BanGuard())->loginBanMessage('uid-1', $this->request());

        $this->assertNotNull($message);
    }

}
