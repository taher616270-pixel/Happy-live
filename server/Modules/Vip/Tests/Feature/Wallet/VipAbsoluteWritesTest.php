<?php

declare(strict_types=1);

namespace Modules\Vip\Tests\Feature\Wallet;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Modules\Vip\Services\Api\VipService;
use Tests\TestCase;

/**
 * The VIP shop's part of the absolute-write family (moved here from the family's RemainingAbsoluteWritesTest). buyVip charged through
 * UserRepository::decrementUserCoins(), an unconditional `decrement` over a model the auth middleware resolved at the top of the request, gated by
 * a `$user->coin_balance < $price` read earlier. Nothing held the row between the read and the write.
 *
 * Measured on the pre-fix code: the balance starts at 1000 and 700 of it is spent by another connection while the request holds its model; a 500 VIP
 * then took the balance to -200 and was granted. And with no concurrency at all, `qty = -3` on a 500 VIP gave 2500 and the VIP (`$qty = $request->qty ?: 1`).
 *
 * Now the charge is one conditional UPDATE whose affected-row count IS the balance check. The concurrency is real: the competing debit runs on a
 * second PDO handle and commits, exactly where another worker would land. No transaction trait, for that reason: a wrapped test hides its rows
 * from the other connection. The legitimate flow is pinned beside the refusals.
 */
final class VipAbsoluteWritesTest extends TestCase
{
    /** @var list<int> */
    private array $users = [];

    /** @var list<int> */
    private array $levels = [];

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('These paths need the MySQL schema.');
        }
        if (! \Illuminate\Support\Facades\Schema::hasTable('user_coin_logs')) {
            $this->markTestSkipped('needs the coin ledger table of the wallet');
        }

        Queue::fake();
        Cache::flush();
        config(['database.connections.race' => config('database.connections.mysql')]);
    }

    protected function tearDown(): void
    {
        DB::setDefaultConnection('mysql');
        DB::purge('race');

        // no transaction wrapped this test, so its rows are removed by hand
        if ($this->users) {
            DB::table('users_vips')->whereIn('user_id', $this->users)->delete();
            DB::table('user_coin_logs')->whereIn('user_id', $this->users)->delete();
            DB::table('users')->whereIn('id', $this->users)->delete();
        }
        if ($this->levels) {
            DB::table('o_vips')->whereIn('id', $this->levels)->delete();
        }

        parent::tearDown();
    }

    private function holder(int $balance): User
    {
        $user = User::factory()->create(['type_user' => 0, 'agency_id' => 0, 'is_host' => 0, 'coin_balance' => $balance]);
        $this->users[] = (int) $user->id;
        DB::table('users')->where('id', $user->id)->update(['coin_balance' => $balance, 'new_gift' => 0]);

        return $user->refresh();
    }

    private function balance(int $userId): ?int
    {
        $value = DB::table('users')->where('id', $userId)->value('coin_balance');

        return $value === null ? null : (int) $value;
    }

    /** a debit that commits on a separate connection while the request under test holds its stale model; gated by `coin_balance >= n` itself */
    private function concurrentDebit(int $userId, int $amount): void
    {
        DB::setDefaultConnection('race');

        try {
            DB::table('users')->where('id', $userId)->where('coin_balance', '>=', $amount)
                ->update(['coin_balance' => DB::raw('coin_balance - ' . $amount)]);
        } finally {
            DB::setDefaultConnection('mysql');
        }
    }

    /** a random level keeps the insert independent of what an earlier run left behind (uq_o_vips_level) */
    private function oVip(int $price): int
    {
        $id = (int) DB::table('o_vips')->insertGetId([
            'name' => 'QA-vip', 'level' => random_int(100000, 999999), 'price' => $price, 'expire' => 30, 'exp' => 0, 'img' => 'qa/vip.png',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->levels[] = $id;

        return $id;
    }

    private function request(array $payload, User $actor): Request
    {
        $request = Request::create('/', 'POST', $payload);
        $request->setUserResolver(fn () => $actor);

        return $request;
    }

    private function catchIt(callable $call): ?\Throwable
    {
        try {
            $call();
        } catch (\Throwable $e) {
            return $e;
        }

        return null;
    }

    public function test_a_vip_the_row_cannot_pay_for_is_refused_and_granted_to_nobody(): void
    {
        $buyer = $this->holder(1000);
        $vip = $this->oVip(500);

        $inFlight = User::find($buyer->id);
        $this->concurrentDebit($buyer->id, 700);

        $thrown = $this->catchIt(fn () => app(VipService::class)->buyVip(
            $this->request(['vip_id' => $vip, 'qty' => 1, 'type' => 0], $inFlight)
        ));

        $this->assertInstanceOf(\Modules\Vip\Support\ShortOfCoins::class, $thrown);
        $this->assertSame(300, $this->balance($buyer->id));
        $this->assertSame(0, (int) DB::table('users_vips')->where('user_id', $buyer->id)->count());
        $this->assertSame(0, (int) DB::table('user_coin_logs')->where('user_id', $buyer->id)->count());
    }

    public function test_a_negative_vip_quantity_cannot_credit_the_buyer(): void
    {
        $buyer = $this->holder(1000);
        $vip = $this->oVip(500);

        $this->catchIt(fn () => app(VipService::class)->buyVip(
            $this->request(['vip_id' => $vip, 'qty' => -3, 'type' => 0], $buyer)
        ));

        $this->assertSame(1000, $this->balance($buyer->id), 'a crafted negative qty credited the buyer');
        $this->assertSame(0, (int) DB::table('users_vips')->where('user_id', $buyer->id)->count());
    }

    public function test_a_paid_vip_is_granted_and_its_ledger_line_is_the_row_it_left(): void
    {
        $buyer = $this->holder(1000);
        $vip = $this->oVip(500);

        app(VipService::class)->buyVip($this->request(['vip_id' => $vip, 'qty' => 1, 'type' => 0], $buyer));

        $this->assertSame(500, $this->balance($buyer->id));
        $this->assertSame(1, (int) DB::table('users_vips')->where('user_id', $buyer->id)->count());

        $log = DB::table('user_coin_logs')->where('user_id', $buyer->id)->latest('id')->first();
        $this->assertSame(-500.0, (float) $log->amount);
        $this->assertSame(1000.0, (float) $log->amount_before);
    }
}
