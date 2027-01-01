<?php

declare(strict_types=1);

namespace Modules\Vip\Tests\Feature\Vip;

use App\Helpers\UserCommon;
use Modules\Mall\Models\Pack;
use App\Models\User;
use Modules\Mall\Models\Ware;
use Modules\Vip\Services\PrivilegeGate;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Vip\Entities\OVip;
use Modules\Vip\Entities\UserVip;
use Tests\TestCase;

/**
 * #1301: a VIP is never written "on" with no end. createUserVip used to write is_used=1, using=1, expire=NULL for a grant called with
 * $isUsed: the activation never ran, the end was never set, no item was given, and the subscription held nothing (the Milestones reward:
 * 95 of them on one client). A grant is born unopened (staged); one that means "start now" is opened by the activation, which sets the
 * end and gives the items. The invariant, over every way of calling it: no row is on without an end.
 */
final class VipGrantStartsTheClockTest extends TestCase
{
    use \Modules\Vip\Tests\Support\RegistersLegacyKinds;

    use \Modules\Vip\Tests\Support\RequiresTheStore;

    /** the store's tests: skipped by name where the store is not installed; the rest run on the VIP alone */
    protected array $storeTests = [
        'test_a_grant_that_does_not_start_stays_unopened_with_its_items_unopened',
        'test_a_grant_that_means_start_now_gets_its_end_and_its_items',
    ];

    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function level(int $privilegeType = 13): array
    {
        $taken = array_merge(DB::table('wares')->pluck('level')->all(), DB::table('o_vips')->pluck('level')->all());
        $level = array_values(array_diff(range(40, 120), array_map('intval', $taken)))[0];
        $vipId = DB::table('o_vips')->insertGetId(['level' => $level, 'name' => 'gc-vip', 'price' => 1, 'expire' => 30, 'img' => 'x.png', 'created_at' => now(), 'updated_at' => now()]);
        foreach ([4, $privilegeType] as $type) {
            $pid = DB::table('vip_privileges')->insertGetId(['name' => "gc-{$type}", 'type' => $type, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('vip_prev')->insert(['o_vip_id' => $vipId, 'o_vip_privilege_id' => $pid]);
        }
        Ware::create(['type' => 4, 'get_type' => 1, 'level' => $level, 'name' => 'gc-frame', 'price' => 1, 'expire' => 5, 'enable' => 1, 'show_img' => 'x.png', 'is_active_for_vip' => 1]);

        return [OVip::findOrFail($vipId), $level];
    }

    /** @return array<string, array{0: mixed}> */
    public static function ways(): array
    {
        return ['null' => [null], 'false' => [false], 'zero' => [0], 'one' => [1], 'true' => [true]];
    }

    /** @dataProvider ways */
    public function test_no_way_of_calling_it_writes_a_subscription_that_is_on_without_an_end(mixed $isUsed): void
    {
        [$vip] = $this->level();
        $user = User::factory()->create();

        $this->assertTrue(app(\Modules\Vip\Support\VipGrant::class)->addVipToUser($user, $vip, 7, null, 'gc-test', $isUsed));

        $row = UserVip::where('user_id', $user->id)->firstOrFail();
        $this->assertFalse((int) $row->is_used === 1 && $row->expire === null, 'on and no end is the dead state');
    }

    public function test_a_grant_that_means_start_now_gets_its_end_and_its_items(): void
    {
        [$vip, $level] = $this->level();
        $user = User::factory()->create();

        $this->assertTrue(app(\Modules\Vip\Support\VipGrant::class)->addVipToUser($user, $vip, 7, null, 'gc-now', 1));

        $row = UserVip::where('user_id', $user->id)->firstOrFail();
        $this->assertSame(1, (int) $row->is_used);
        $this->assertSame(1, (int) $row->using);
        $this->assertNotNull($row->expire, 'the clock is running');
        $this->assertEqualsWithDelta(time() + 7 * 86400, (int) $row->expire, 120, 'an end of days x qty from now');
        $this->assertNotNull($user->fresh()->UserVip, 'the user holds an active VIP');
        $this->assertTrue(Pack::where('user_id', $user->id)->where('type', 4)->where('vip_user_id', $row->id)->exists(), 'its item was given');
        $this->assertTrue(PrivilegeGate::make()->has($user->fresh(), 13), 'and its privilege holds');
    }

    public function test_a_grant_that_does_not_start_stays_unopened_with_its_items_unopened(): void
    {
        [$vip] = $this->level();
        $user = User::factory()->create();

        $this->assertTrue(app(\Modules\Vip\Support\VipGrant::class)->addVipToUser($user, $vip, 7, null, 'gc-staged'));

        $row = UserVip::where('user_id', $user->id)->firstOrFail();
        $this->assertSame([0, 0, 0], [(int) $row->is_used, (int) $row->using, (int) $row->num_used]);
        $this->assertNull($row->expire, 'the length starts at the first use');
        $pack = Pack::where('user_id', $user->id)->where('type', 4)->firstOrFail();
        $this->assertNull($pack->expire, 'the staged item has no end either');
        $this->assertNull($user->fresh()->UserVip, 'and holds nothing yet');
    }

    public function test_starting_now_replaces_the_one_that_was_running_as_the_use_button_does(): void
    {
        [$first] = $this->level();
        [$second] = $this->level();
        $user = User::factory()->create();
        $this->assertTrue(app(\Modules\Vip\Support\VipGrant::class)->addVipToUser($user, $first, 7, null, 'gc-a', 1));
        $this->assertTrue(app(\Modules\Vip\Support\VipGrant::class)->addVipToUser($user, $second, 7, null, 'gc-b', 1));

        $on = UserVip::where('user_id', $user->id)->where('is_used', 1)->get();

        $this->assertCount(1, $on, 'one subscription on at a time');
        $this->assertSame($second->id, (int) $on->first()->vip_id);
        $this->assertNotNull($on->first()->expire);
    }
}
