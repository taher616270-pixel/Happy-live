<?php

namespace Modules\Vip\Tests\Feature\Wear;

use Illuminate\Support\Facades\DB;
use Tests\Support\TwoProcessRace;
use Tests\TestCase;

/**
 * #651: the VIP's main button pressed ON and OFF at the same instant (two real PHP processes, committed rows). Whoever wins, the
 * end state must be one of the two whole states, never a mix: VIP on with ALL its items worn and the columns saying so, or VIP
 * off with NONE of them worn and the columns empty.
 */
class VipMainSwitchRaceTest extends TestCase
{
    use \Modules\Vip\Tests\Support\RequiresTheStore;

    /** the store's tests: skipped by name where the store is not installed; the rest run on the VIP alone */
    protected array $storeTests = [
        'test_on_and_off_at_once_leave_one_whole_state',
    ];

    /** @var list<int> */
    private array $userIds = [];

    /** @var list<int> */
    private array $wareIds = [];

    private ?int $levelId = null;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs MySQL row locks');
        }
    }

    protected function tearDown(): void
    {
        if ($this->userIds) {
            DB::table('packs')->whereIn('user_id', $this->userIds)->delete();
            DB::table('users_vips')->whereIn('user_id', $this->userIds)->delete();
            DB::table('users')->whereIn('id', $this->userIds)->delete();
        }
        if ($this->wareIds) {
            DB::table('wares')->whereIn('id', $this->wareIds)->delete();
        }
        if ($this->levelId) {
            DB::table('o_vips')->where('id', $this->levelId)->delete();
        }
        parent::tearDown();
    }

    private function pack(int $userId, int $type, int $vip): int
    {
        $ware = (int) DB::table('wares')->insertGetId(['name' => 'VMSR', 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => $type, 'get_type' => 1, 'price' => 1, 'expire' => 30, 'num' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->wareIds[] = $ware;

        return (int) DB::table('packs')->insertGetId([
            'user_id' => $userId, 'type' => $type, 'target_id' => $ware, 'is_used' => 0, 'using' => 1, 'get_type' => 1, 'num' => 1, 'use_num' => 1,
            'vip_user_id' => $vip, 'expire' => time() + 864000, 'days' => 10, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_on_and_off_at_once_leave_one_whole_state(): void
    {
        $worker = base_path('Modules/Vip/Tests/Support/wear_race_worker.php');
        $env = ['DB_DATABASE' => (string) config('database.connections.' . config('database.default') . '.database'), 'APP_ENV' => 'testing'];
        $level = (int) \Modules\Vip\Entities\OVip::create(['name' => 'QA-VMSR-' . uniqid(), 'level' => (int) DB::table('o_vips')->max('level') + random_int(1, 40), 'price' => 1000, 'expire' => 30, 'img' => 'qa/vip.png'])->id;
        $this->levelId = $level;

        for ($round = 0; $round < 4; $round++) {
            $user = (int) DB::table('users')->insertGetId(['name' => 'VMSR', 'uid' => random_int(10000000, 99999999), 'coin_balance' => 0, 'created_at' => now(), 'updated_at' => now()]);
            $this->userIds[] = $user;
            $vip = (int) DB::table('users_vips')->insertGetId([
                'user_id' => $user, 'vip_id' => $level, 'expire' => time() + 864000, 'dash_user_id' => 0, 'is_used' => 0, 'num_used' => 1, 'using' => 1,
                'days' => 10, 'qty' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $frame = $this->pack($user, 4, $vip);
            $bubble = $this->pack($user, 5, $vip);
            $icon = $this->pack($user, 18, $vip);

            $r = TwoProcessRace::run($worker, [$user, 'activate', $vip, '{barrier}'], [$user, 'deactivate', $vip, '{barrier}'], 1, ['env' => $env, 'settle_ms' => 2500])[0];
            $label = "round {$round}: " . json_encode([$r['a']['lines'] ?? null, $r['b']['lines'] ?? null]);
            foreach (["a", "b"] as $side) {
                $this->assertMatchesRegularExpression('/^(ok|EXC )/', (string) (end($r[$side]['lines']) ?: ''), "{$label}: worker {$side} did not run the action (a worker that died proves nothing)");
            }

            $on = (int) DB::table('users_vips')->where('id', $vip)->value('is_used');
            $used = array_map(fn ($id) => (int) DB::table('packs')->where('id', $id)->value('is_used'), [$frame, $bubble, $icon]);
            $u = DB::table('users')->where('id', $user)->first();
            $wareOf = fn ($id) => (int) DB::table('packs')->where('id', $id)->value('target_id');

            if ($on === 1) {
                $this->assertSame([1, 1, 1], $used, "{$label}: VIP on but not all of its items are");
                $this->assertSame([$wareOf($frame), $wareOf($bubble)], [(int) $u->dress_1, (int) $u->dress_2], "{$label}: columns disagree with the worn items");
            } else {
                $this->assertSame([0, 0, 0], $used, "{$label}: VIP off but some of its items are on");
                $this->assertSame([null, null], [$u->dress_1, $u->dress_2], "{$label}: columns still point at an off VIP's items");
            }
        }
    }
}
