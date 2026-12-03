<?php

namespace Tests\Feature\Auth;

use App\Domain\Services\DeviceHistoryService;
use App\Models\User;
use App\Models\UserDevicesHistory;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** One phone is one row of the account's device list: the same id again updates the row, a new id adds one. */
class DeviceIdentityTest extends TestCase
{
    use DatabaseTransactions;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function rows(User $user)
    {
        return UserDevicesHistory::query()->where('user_id', $user->id)->get();
    }

    public function test_the_same_device_id_again_updates_the_row_instead_of_adding_one(): void
    {
        $user = User::factory()->create();
        $service = new DeviceHistoryService();

        Carbon::setTestNow('2026-11-01 10:00:00');
        $service->saveDeviceUser($user->id, '329379c5bd2ec2de', 'samsung SM-A175F', 'Android 14');
        Carbon::setTestNow('2026-11-01 12:00:00');
        $service->saveDeviceUser($user->id, '329379c5bd2ec2de', 'samsung SM-A175F', 'Android 15');

        $rows = $this->rows($user);
        $this->assertCount(1, $rows);
        $this->assertSame('Android 15', $rows[0]->os_version);
        $this->assertSame('2026-11-01 12:00:00', $rows[0]->updated_at->format('Y-m-d H:i:s'), 'last use moves forward');
        $this->assertSame('2026-11-01 10:00:00', $rows[0]->created_at->format('Y-m-d H:i:s'), 'first use stays');
    }

    public function test_a_repeat_that_says_nothing_about_the_phone_keeps_what_was_stored_but_still_marks_the_use(): void
    {
        $user = User::factory()->create();
        $service = new DeviceHistoryService();

        Carbon::setTestNow('2026-11-01 10:00:00');
        $service->saveDeviceUser($user->id, 'dev-aaaaaaaa', 'Pixel 9', 'Android 15');
        Carbon::setTestNow('2026-11-02 10:00:00');
        $service->saveDeviceUser($user->id, 'dev-aaaaaaaa');

        $rows = $this->rows($user);
        $this->assertCount(1, $rows);
        $this->assertSame('Pixel 9', $rows[0]->device_model);
        $this->assertSame('2026-11-02 10:00:00', $rows[0]->updated_at->format('Y-m-d H:i:s'));
    }

    public function test_a_different_device_id_is_a_new_row(): void
    {
        $user = User::factory()->create();
        $service = new DeviceHistoryService();

        $service->saveDeviceUser($user->id, '329379c5bd2ec2de', 'samsung SM-A175F', 'Android 15');
        $service->saveDeviceUser($user->id, '8d4569d40f4c6613', 'samsung SM-A175F', 'Android 15');

        $this->assertCount(2, $this->rows($user));
    }

    public function test_the_same_device_id_under_another_account_is_that_accounts_own_row(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $service = new DeviceHistoryService();

        $service->saveDeviceUser($a->id, 'shared-phone-0001', 'Pixel 9', 'Android 15');
        $service->saveDeviceUser($b->id, 'shared-phone-0001', 'Pixel 9', 'Android 15');
        $service->saveDeviceUser($b->id, 'shared-phone-0001', 'Pixel 9', 'Android 15');

        $this->assertCount(1, $this->rows($a));
        $this->assertCount(1, $this->rows($b));
    }
}
