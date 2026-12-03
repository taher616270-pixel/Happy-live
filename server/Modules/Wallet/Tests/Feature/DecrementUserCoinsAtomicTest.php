<?php

namespace Modules\Wallet\Tests\Feature;

use App\Domain\Repositories\UserRepository;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Modules\Wallet\Exceptions\NotInfMoneyException;
use Tests\TestCase;

/**
 * UserRepository::decrementUserCoins (bound to the wallet's UserCoinsRepository): the one atomic debit of users.coin_balance. One conditional UPDATE whose
 * affected-row count IS the balance check, arithmetic in MySQL over COALESCE(coin_balance, 0) (the column is nullable; a balance computed in PHP wrote -500
 * on 2026-09-15). The concurrency is real: the competing debit commits on a second PDO handle ('race'), so there is no transaction trait.
 * (Adopted from Family's absolute-writes test, 11-06; the family/mall/VIP/CP paths that call it are tested by their own features.)
 */
class DecrementUserCoinsAtomicTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('These paths need the MySQL schema.');
        }

        Queue::fake();
        Cache::flush();

        config(['database.connections.race' => config('database.connections.mysql')]);
    }

    protected function tearDown(): void
    {
        DB::setDefaultConnection('mysql');
        DB::purge('race');

        parent::tearDown();
    }

    private function holder(?int $balance): User
    {
        $user = User::factory()->create([
            'type_user' => 0,
            'agency_id' => 0,
            'is_host'   => 0,
            'coin_balance'        => $balance ?? 0,
        ]);

        DB::table('users')->where('id', $user->id)->update([
            'coin_balance'        => $balance,
            'new_gift'  => 0,
        ]);

        return $user->refresh();
    }

    private function balance(int $userId): ?int
    {
        $value = DB::table('users')->where('id', $userId)->value('coin_balance');

        return $value === null ? null : (int) $value;
    }

    private function giftBadge(int $userId): int
    {
        return (int) DB::table('users')->where('id', $userId)->value('new_gift');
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

    // ==================================================================
    // 6. The one statement all four of them now share
    // ==================================================================

    /**
     * users.coin_balance is nullable. `coin_balance = coin_balance - 500` in MySQL leaves NULL, so the old
     * decrement did not drive a NULL wallet negative the way the admin screens
     * did - it did something quieter: the balance stayed NULL, the statement
     * reported success, and the goods were handed over for nothing. (The PHP
     * half of the same column, `@$user->coin_balance - 500`, wrote -500 on 2026-09-15.)
     * COALESCE makes a NULL wallet read as zero and refuse.
     */
    public function test_a_null_balance_is_refused_rather_than_driven_negative_or_wiped(): void
    {
        $user = $this->holder(null);
        $this->assertNull($this->balance($user->id), 'the fixture must really be NULL');

        $thrown = $this->catchIt(fn () => app(UserRepository::class)->decrementUserCoins($user, 500));

        $this->assertInstanceOf(NotInfMoneyException::class, $thrown);
        $this->assertNull($this->balance($user->id), 'a refused debit writes nothing at all');
    }

    /**
     * A price of zero is a configuration, not a refusal - and it must skip the
     * statement, since a debit of nothing changes no row and would read back
     * as "balance too low".
     */
    public function test_a_free_item_is_not_mistaken_for_an_unaffordable_one(): void
    {
        $user = $this->holder(1000);

        $after = app(UserRepository::class)->decrementUserCoins($user, 0);

        $this->assertSame(1000, $after);
        $this->assertSame(1000, $this->balance($user->id));
    }

    public function test_the_exact_balance_still_buys_the_thing_it_exactly_covers(): void
    {
        $user = $this->holder(500);

        $after = app(UserRepository::class)->decrementUserCoins($user, 500);

        $this->assertSame(0, $after, 'the gate is `coin_balance >= price`, not `coin_balance > price`');
        $this->assertSame(0, $this->balance($user->id));
    }

    /**
     * Two workers, one balance: the row decides, not the models.
     */
    public function test_two_concurrent_charges_cannot_both_spend_one_balance(): void
    {
        $user = $this->holder(1000);

        $first  = User::find($user->id);
        $second = User::find($user->id);

        app(UserRepository::class)->decrementUserCoins($first, 800);

        DB::setDefaultConnection('race');
        try {
            $thrown = $this->catchIt(fn () => app(UserRepository::class)->decrementUserCoins($second, 800));
        } finally {
            DB::setDefaultConnection('mysql');
        }

        $this->assertInstanceOf(NotInfMoneyException::class, $thrown);
        $this->assertSame(200, $this->balance($user->id), 'no coins created, none lost');
    }

    /**
     * The model the caller keeps using has to carry the post-debit figure, and
     * has to be synced: several callers save() it again a few lines down, and
     * an unsynced `coin_balance` would be written back absolutely and undo the charge.
     */
    public function test_the_charge_leaves_the_caller_a_model_that_cannot_undo_it(): void
    {
        $user = $this->holder(1000);

        app(UserRepository::class)->decrementUserCoins($user, 400);

        $this->assertEquals(600, $user->coin_balance);

        $user->name = 'qa-renamed';
        $user->save();

        $this->assertSame(600, $this->balance($user->id), 'a later save() must not write the pre-debit balance back');
    }

    public function test_a_debit_never_raises_the_gift_badge(): void
    {
        $user = $this->holder(1000);

        app(UserRepository::class)->decrementUserCoins($user, 400);

        $this->assertSame(
            0,
            $this->giftBadge($user->id),
            'User::boot() raises new_gift only when coin_balance goes UP; the replacement statement must not raise it at all'
        );
    }
}
