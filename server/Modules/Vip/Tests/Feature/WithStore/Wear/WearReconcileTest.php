<?php

namespace Modules\Vip\Tests\Feature\WithStore\Wear;

use Modules\Mall\Models\Pack;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * #607: wear:reconcile. Dry run writes nothing; --apply puts the shapes the old writers left right and a
 * second run finds nothing; --only-expired is the hourly sweep. Every user below is built in a broken shape.
 */
class WearReconcileTest extends TestCase
{
    use \Modules\Vip\Tests\Support\RequiresTheStore;

    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
    }

    private function user(array $extra = []): int
    {
        return DB::table('users')->insertGetId($extra + ['name' => 'WEARRC', 'uid' => random_int(10000000, 99999999), 'coin_balance' => 0, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function ware(int $type): int
    {
        return DB::table('wares')->insertGetId(['name' => 'WEARRC-' . uniqid(), 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => $type, 'get_type' => 4, 'price' => 1, 'expire' => 30, 'num' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function pack(int $userId, int $type, array $extra = []): int
    {
        return DB::table('packs')->insertGetId($extra + [
            'user_id' => $userId, 'type' => $type, 'target_id' => $this->ware($type), 'is_used' => 0, 'using' => 1, 'get_type' => 4,
            'num' => 1, 'expire' => time() + 86400 * 10, 'days' => 10, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function dress(int $userId, string $col): ?int
    {
        $v = DB::table('users')->where('id', $userId)->value($col);

        return $v === null ? null : (int) $v;
    }

    /** @param list<int> $userIds */
    private function snapshot(array $userIds): string
    {
        return json_encode([
            DB::table('users')->whereIn('id', $userIds)->orderBy('id')->get(['id', 'dress_1', 'dress_2', 'dress_3'])->all(),
            DB::table('packs')->whereIn('user_id', $userIds)->orderBy('id')->get(['id', 'is_used', 'expire', 'using', 'deleted_at'])->all(),
        ]);
    }

    /** @return array{0: array<string,int>, 1: list<int>} */
    private function brokenWorld(): array
    {
        $ids = [];
        // A: two bubbles in use, the column on neither (what DedicateAction left)
        $a = $ids[] = $this->user();
        $a1 = $this->pack($a, 5, ['is_used' => 1, 'updated_at' => now()->subHour()]);
        $a2 = $this->pack($a, 5, ['is_used' => 1, 'updated_at' => now()->subMinute()]);
        // B: the column points at a frame that ended (nothing clears it on expiry)
        $b = $ids[] = $this->user(['dress_1' => $this->ware(4)]);
        $this->pack($b, 4, ['is_used' => 1, 'expire' => time() - 100]);
        // C: a pack worn, the column empty
        $c = $ids[] = $this->user();
        $c1 = $this->pack($c, 6, ['is_used' => 1]);
        // D: fine already
        $d = $ids[] = $this->user();
        $d1 = $this->pack($d, 4, ['is_used' => 1]);
        DB::table('users')->where('id', $d)->update(['dress_1' => DB::table('packs')->where('id', $d1)->value('target_id')]);
        // E: an unopened pack in use, the column empty: not worn, and not ours to open
        $e = $ids[] = $this->user();
        $e1 = $this->pack($e, 6, ['is_used' => 1, 'using' => 0, 'expire' => null, 'days' => 5]);

        return [compact('a', 'a1', 'a2', 'b', 'c', 'c1', 'd', 'e', 'e1'), $ids];
    }

    public function test_a_dry_run_writes_nothing_and_reports_the_differences(): void
    {
        $this->requireFeatures('Vip');
        [, $ids] = $this->brokenWorld();
        $before = $this->snapshot($ids);

        $this->artisan('wear:reconcile')->expectsOutputToContain('dry run: nothing written')->assertExitCode(0);

        $this->assertSame($before, $this->snapshot($ids));
    }

    public function test_apply_puts_each_broken_shape_right_and_a_second_run_finds_nothing(): void
    {
        $this->requireFeatures('Vip');
        [$w, $ids] = $this->brokenWorld();

        $this->artisan('wear:reconcile --apply')->assertExitCode(0);

        $this->assertSame([$w['a2']], Pack::query()->where('user_id', $w['a'])->where('is_used', 1)->pluck('id')->all(), 'the newest of two worn stays');
        $this->assertSame((int) DB::table('packs')->where('id', $w['a2'])->value('target_id'), $this->dress($w['a'], 'dress_2'));
        $this->assertNull($this->dress($w['b'], 'dress_1'), 'the column no longer points at an ended frame');
        $this->assertSame((int) DB::table('packs')->where('id', $w['c1'])->value('target_id'), $this->dress($w['c'], 'dress_3'));
        $this->assertNull($this->dress($w['e'], 'dress_3'));
        $unopened = DB::table('packs')->where('id', $w['e1'])->first();
        $this->assertNull($unopened->expire, 'a clock that was never started is not started here');
        $this->assertSame(1, (int) $unopened->is_used);

        $after = $this->snapshot($ids);
        $this->artisan('wear:reconcile --apply')->assertExitCode(0);
        $this->assertSame($after, $this->snapshot($ids), 'idempotent: the second run changes nothing');
    }

    public function test_only_expired_touches_just_the_users_whose_worn_pack_ended(): void
    {
        $this->requireFeatures('Vip');
        [$w] = $this->brokenWorld();

        $this->artisan('wear:reconcile --apply --only-expired')->assertExitCode(0);

        $this->assertNull($this->dress($w['b'], 'dress_1'), 'the ended frame is cleared');
        $this->assertCount(2, Pack::query()->where('user_id', $w['a'])->where('is_used', 1)->get(), "user A is not this sweep's business");
        $this->assertNull($this->dress($w['c'], 'dress_3'), 'nor is C');
    }

    public function test_it_never_deletes_a_pack_and_a_deleted_pack_wears_nothing(): void
    {
        $this->requireFeatures('Vip');
        $u = $this->user();
        $p = $this->pack($u, 5, ['is_used' => 1]);
        Pack::query()->where('id', $p)->delete();   // soft delete
        DB::table('users')->where('id', $u)->update(['dress_2' => 77]);
        $count = DB::table('packs')->where('user_id', $u)->count();

        $this->artisan('wear:reconcile --apply')->assertExitCode(0);

        $this->assertSame($count, DB::table('packs')->where('user_id', $u)->count());
        $this->assertNull($this->dress($u, 'dress_2'));
    }
}
