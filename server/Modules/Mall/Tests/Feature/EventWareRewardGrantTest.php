<?php

namespace Modules\Mall\Tests\Feature;

use App\Facades\CustomNotification;
use App\Services\Rewards\RewardDuration;
use App\Services\Rewards\RewardGrant;
use App\Services\Rewards\RewardSource;
use App\Services\Rewards\RewardSpec;
use App\Services\Rewards\SkipReason;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The event-prize ware the bag registers on the reward port: a pack with the product's own days, or the days the caller names. */
class EventWareRewardGrantTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('app_features')->updateOrInsert(['slug' => 'mall'], ['status' => 1]);
        \App\Support\FeatureSwitch::flush();
        \App\Services\AppFeatureService::forgetStatus('mall');
    }

    protected function tearDown(): void
    {
        \App\Services\AppFeatureService::forgetStatus('mall');
        parent::tearDown();
    }

    private function user(): int
    {
        return (int) DB::table('users')->insertGetId(['name' => 'EW1', 'uid' => random_int(10000000, 99999999), 'coin_balance' => 0, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function ware(array $x = []): int
    {
        return (int) DB::table('wares')->insertGetId($x + [
            'name' => 'EW-WARE', 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => 4, 'get_type' => 4, 'price' => 100,
            'expire' => 7, 'num' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_the_type_is_registered_by_the_bag_and_grants_a_pack_of_the_ware(): void
    {
        CustomNotification::spy();
        $grants = app(RewardGrant::class);
        $this->assertArrayHasKey('event_ware', $grants->registered());
        $this->assertStringContainsString('Modules\\Mall\\', $grants->registered()['event_ware']);

        $user = $this->user();
        $ware = $this->ware();
        $spec = new RewardSpec('event_ware', $ware, RewardDuration::productDefault());
        $granter = $grants->for('event_ware');

        $this->assertNull($granter->check($spec));
        $this->assertTrue($granter->grant($user, $spec, RewardSource::of('Event', '9'))->isGranted());
        $this->assertSame(1, DB::table('packs')->where('user_id', $user)->where('target_id', $ware)->where('receive_type', 'Event:9')->count());
    }

    public function test_a_missing_ware_is_skipped_and_writes_nothing(): void
    {
        $user = $this->user();
        $granter = app(RewardGrant::class)->for('event_ware');
        $spec = new RewardSpec('event_ware', 999999999, RewardDuration::productDefault());

        $this->assertSame(SkipReason::TargetMissing, $granter->check($spec));
        $outcome = $granter->grant($user, $spec, RewardSource::of('Event', '9'));
        $this->assertFalse($outcome->isGranted());
        $this->assertSame(SkipReason::TargetMissing, $outcome->reason());
        $this->assertSame(0, DB::table('packs')->where('user_id', $user)->count());
    }
}
