<?php

namespace Tests\Feature\Bans;

use App\Services\BanGuard;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;

/**
 * When the app cannot read the device id it sends a marker instead
 * ('failed_to_get_deviceId', 'null_device_id'), and login stores it. A device
 * ban on that value is a ban on every phone that failed the same way.
 */
class PlaceholderDeviceIdTest extends TestCase
{
    use AppliesPanelBans;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        Cache::flush();
        Queue::fake();
    }

    private function requestFrom(string $device): Request
    {
        $request = Request::create('/api/probe', 'GET', server: ['REMOTE_ADDR' => '203.0.113.77']);
        $request->headers->set('x-device-token', $device);

        return $request;
    }

    public function test_an_existing_ban_on_a_placeholder_does_not_block_another_account_sending_it(): void
    {
        $banned = $this->appUser()->fresh();
        foreach (['failed_to_get_deviceId', 'null_device_id', ''] as $placeholder) {
            DB::table('bans')->insert([
                'uid' => $banned->uid ?? $banned->id, 'user_id' => $banned->id, 'type' => 'device', 'device_number' => $placeholder,
                'duration' => 24, 'expires_at' => now()->addDay(), 'user_type' => 0, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $other = $this->appUser(['device_token' => 'failed_to_get_deviceId'])->fresh();

        foreach (['failed_to_get_deviceId', 'FAILED_TO_GET_DEVICEID', 'null_device_id', ''] as $header) {
            Cache::flush();
            $this->assertNull(
                app(BanGuard::class)->loginBanMessage($other, $this->requestFrom($header)),
                "an account sending '{$header}' was blocked by another account's device ban"
            );
        }

        $this->assertNotNull(app(BanGuard::class)->loginBanMessage($banned, $this->requestFrom('failed_to_get_deviceId')), 'the banned account itself is still banned');
    }
}
