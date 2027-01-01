<?php

namespace Modules\Vip\Tests\Feature\Wear;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\TwoProcessRace;
use Tests\TestCase;

/**
 * #700 review: the owner sends an unstarted VIP away while the same owner wears one of its items (two real PHP processes, committed
 * rows). Whoever wins, the end state is one whole state: the VIP and ALL its items with the receiver and nothing on, or the VIP on,
 * with the owner, and its items with the owner too - never a subscription on one side and its items on the other.
 *
 * Each round is a test of its own (a data set): six rounds of two real processes in one test ran past the 180 s the heavy runner allows, so the
 * file could not be judged; a round alone is about twenty seconds and the file is run in slices (--filter 'round [0-2]').
 */
class SendVipRaceTest extends TestCase
{
    /** @var list<int> */
    private array $userIds = [];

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

    private function user(): array
    {
        $uid = random_int(10000000, 99999999);
        $id = (int) DB::table('users')->insertGetId(['name' => 'SVR', 'uid' => $uid, 'coin_balance' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $this->userIds[] = $id;

        return [$id, $uid];
    }

    /** @return array<string, array{0:int}> */
    public static function rounds(): array
    {
        return array_combine(array_map(fn (int $i) => "round {$i}", range(0, 5)), array_map(fn (int $i) => [$i], range(0, 5)));
    }

    #[DataProvider('rounds')]
    public function test_send_and_first_wear_at_once_leave_one_whole_state(int $round): void
    {
        $worker = base_path('Modules/Vip/Tests/Support/wear_race_worker.php');
        $env = ['DB_DATABASE' => (string) config('database.connections.' . config('database.default') . '.database'), 'APP_ENV' => 'testing'];
        $level = (int) \Modules\Vip\Entities\OVip::create(['name' => 'QA-SVR-' . uniqid(), 'level' => (int) DB::table('o_vips')->max('level') + random_int(1, 40), 'price' => 1000, 'expire' => 30, 'img' => 'qa/vip.png'])->id;
        $this->levelId = $level;

        [$from] = $this->user();
        [$to, $toUid] = $this->user();
        $vip = (int) DB::table('users_vips')->insertGetId([
            'user_id' => $from, 'vip_id' => $level, 'expire' => null, 'dash_user_id' => 0, 'is_used' => 0, 'num_used' => 0, 'using' => 0,
            'days' => 30, 'qty' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $packs = [];
        foreach ([4, 5] as $type) {
            $ware = (int) DB::table('wares')->insertGetId(['name' => 'SVR', 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => $type, 'get_type' => 1, 'price' => 1, 'expire' => 30, 'num' => 1, 'created_at' => now(), 'updated_at' => now()]);
            $this->wareIds[] = $ware;
            $packs[] = (int) DB::table('packs')->insertGetId([
                'user_id' => $from, 'type' => $type, 'target_id' => $ware, 'is_used' => 0, 'using' => 0, 'get_type' => 1, 'num' => 1, 'use_num' => 1,
                'vip_user_id' => $vip, 'expire' => null, 'days' => 30, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $r = TwoProcessRace::run($worker, [$from, 'wear', $packs[0], '{barrier}'], [$from, 'sendvip', $vip . ':' . $toUid, '{barrier}'], 1, ['env' => $env, 'settle_ms' => 2500])[0];
        $label = "round {$round}: " . json_encode([$r['a']['lines'] ?? null, $r['b']['lines'] ?? null]);

        $v = DB::table('users_vips')->where('id', $vip)->first();
        $rows = DB::table('packs')->whereIn('id', $packs)->get();
        $this->assertSame([(int) $v->user_id], $rows->pluck('user_id')->map(fn ($i) => (int) $i)->unique()->values()->all(), "{$label}: the items are not with their subscription");
        if ((int) $v->user_id === $to) {
            $this->assertSame(0, (int) $v->is_used, "{$label}: handed over running");
            $this->assertSame([0, 0], $rows->pluck('is_used')->map(fn ($i) => (int) $i)->all(), "{$label}: an item is on for the receiver");
        } else {
            $this->assertSame(1, (int) $v->is_used, "{$label}: stayed with the owner, but the wear did not start it");
            $this->assertSame(1, (int) $rows->firstWhere('id', $packs[0])->is_used, "{$label}: VIP on, the worn item is not");
            $this->assertNotNull($v->expire, "{$label}: on, with no end");
        }
    }
}
