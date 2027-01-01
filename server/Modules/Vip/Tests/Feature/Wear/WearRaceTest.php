<?php

namespace Modules\Vip\Tests\Feature\Wear;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * #607 (Mariam's review): a mutation that removed the `users` row lock from WearService::wear passed 37 tests and the
 * real race still left the packs and users.dress_N disagreeing 4 times in 4. Single-process tests cannot see that: one
 * connection never waits for itself. So this runs the three shapes that raced, each as TWO real PHP processes on
 * committed rows, released together by a barrier file, and checks the end state: at most one pack of the type worn,
 * and users.dress_2 is exactly that pack's ware (or NULL when none is).
 *
 *   A  wear(p1)            || wear(p2)               both from the bag
 *   B  wear(p1)            || unwear(p1)
 *   C  wear(p1, bag)       || VipCommon::deactivateVip (a VIP with a worn pack)
 *
 * No DatabaseTransactions: it would put both workers on this connection's uncommitted rows. The rows are real, tagged
 * and removed in tearDown.
 */
class WearRaceTest extends TestCase
{
    private const ROUNDS = 3;

    /** @var list<int> */
    private array $userIds = [];

    /** @var list<int> */
    private array $wareIds = [];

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
        parent::tearDown();
    }

    private function pack(int $userId, array $extra = []): int
    {
        $ware = DB::table('wares')->insertGetId(['name' => 'WEARRACE', 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => 5, 'get_type' => 4, 'price' => 1, 'expire' => 30, 'created_at' => now(), 'updated_at' => now()]);
        $this->wareIds[] = $ware;

        return (int) DB::table('packs')->insertGetId($extra + [
            'user_id' => $userId, 'type' => 5, 'target_id' => $ware, 'is_used' => 0, 'using' => 1, 'get_type' => 4, 'num' => 1,
            'expire' => time() + 864000, 'days' => 10, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /**
     * @param  list<array{0:string,1:int}>  $actions
     * @return list<string>
     */
    private function raceTwo(int $userId, array $actions): array
    {
        $dir = sys_get_temp_dir() . '/wear-race-' . uniqid();
        mkdir($dir, 0777, true);
        $barrier = $dir . '/go';
        $worker = dirname(__DIR__, 2) . '/Support/wear_race_worker.php';

        $env = array_merge(getenv(), ['DB_DATABASE' => (string) config('database.connections.' . config('database.default') . '.database'), 'APP_ENV' => 'testing']);
        $procs = [];
        foreach ($actions as $i => [$action, $arg]) {
            $cmd = escapeshellarg(PHP_BINARY) . ' -d display_errors=0 -d error_reporting=0 ' . escapeshellarg($worker)
                . ' ' . $userId . ' ' . $action . ' ' . $arg . ' ' . escapeshellarg($barrier);
            $procs[$i] = proc_open($cmd, [1 => ['file', "$dir/out$i", 'w'], 2 => ['file', "$dir/err$i", 'w']], $pipes, null, $env);
        }

        // both must be booted and waiting before the gate opens, or it is not a race
        usleep(3_000_000);
        touch($barrier);

        $outs = [];
        foreach ($procs as $i => $p) {
            proc_close($p);
            $lines = array_values(array_filter(array_map('trim', explode("\n", (string) file_get_contents("$dir/out$i")))));
            $outs[] = (string) end($lines);
        }
        array_map('unlink', glob($dir . '/*'));
        @rmdir($dir);

        return $outs;
    }

    /** @param list<string> $outs */
    private function assertAgrees(int $userId, array $outs, string $label): void
    {
        $used = DB::table('packs')->where('user_id', $userId)->where('type', 5)->where('is_used', 1)->pluck('target_id')->map(fn ($v) => (int) $v)->all();
        $dress = DB::table('users')->where('id', $userId)->value('dress_2');
        $dress = $dress === null ? null : (int) $dress;

        $this->assertLessThanOrEqual(1, count($used), "{$label}: two packs worn at once; workers: " . json_encode($outs));
        $this->assertSame($used[0] ?? null, $dress, "{$label}: users.dress_2 disagrees with the worn pack; workers: " . json_encode($outs));
        foreach ($outs as $out) {
            $this->assertStringNotContainsString('1213', $out, "{$label}: a deadlock reached the caller: {$out}");
        }
    }

    private function newUser(): int
    {
        $id = (int) DB::table('users')->insertGetId(['name' => 'WEARRACE', 'uid' => random_int(10000000, 99999999), 'coin_balance' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $this->userIds[] = $id;

        return $id;
    }

    /**
     * A VIP row with one worn VIP pack of the same type; the user's column points at it.
     *
     * @return array{0:int,1:int,2:int}
     */
    private function userWithWornVipPack(): array
    {
        $uid = $this->newUser();
        $vipLevel = (int) (DB::table('o_vips')->value('id') ?? 1);
        $vip = (int) DB::table('users_vips')->insertGetId(['user_id' => $uid, 'vip_id' => $vipLevel, 'expire' => time() + 864000, 'dash_user_id' => 0, 'is_used' => 1, 'num_used' => 1, 'using' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $vipPack = $this->pack($uid, ['get_type' => 1, 'vip_user_id' => $vip, 'is_used' => 1, 'worn_at' => now()->subMinute()]);
        DB::table('users')->where('id', $uid)->update(['dress_2' => DB::table('packs')->where('id', $vipPack)->value('target_id')]);

        return [$uid, $vip, $vipPack];
    }

    public function test_two_wears_of_the_same_type_leave_one_worn_pack_and_the_column_agrees(): void
    {
        for ($r = 0; $r < self::ROUNDS; $r++) {
            $uid = $this->newUser();
            [$p1, $p2] = [$this->pack($uid), $this->pack($uid)];

            $this->assertAgrees($uid, $this->raceTwo($uid, [['wear', $p1], ['wear', $p2]]), "A round {$r}");
        }
    }

    public function test_a_wear_racing_its_own_unwear_ends_consistent(): void
    {
        for ($r = 0; $r < self::ROUNDS; $r++) {
            $uid = $this->newUser();
            $p1 = $this->pack($uid);

            $this->assertAgrees($uid, $this->raceTwo($uid, [['wear', $p1], ['unwear', $p1]]), "B round {$r}");
        }
    }

    public function test_a_wear_racing_the_end_of_a_vip_ends_consistent(): void
    {
        for ($r = 0; $r < self::ROUNDS; $r++) {
            [$uid, $vip] = $this->userWithWornVipPack();
            $p1 = $this->pack($uid);

            $this->assertAgrees($uid, $this->raceTwo($uid, [['wear', $p1], ['deactivate', $vip]]), "C round {$r}");
        }
    }

}
