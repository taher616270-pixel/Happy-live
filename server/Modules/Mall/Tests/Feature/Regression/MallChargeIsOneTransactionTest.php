<?php

namespace Modules\Mall\Tests\Feature\Regression;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Mall\Services\MallService;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * A pack bought (or extended) and then not paid for: the grant and the charge are one transaction
 * (moved from the family tests, 11-06; the seam kills the request right before the coin debit).
 */
class MallChargeIsOneTransactionTest extends RegressionTestCase
{
    use \Modules\Mall\Tests\Support\OpensTheWallet;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWallet();
    }

    // ---------------------------------------------------------------- seam

    /**
     * Kill the request immediately BEFORE the first statement whose SQL contains
     * $sqlNeedle. One-shot: it disarms itself the moment it fires.
     *
     * beforeExecuting() runs inside Connection::run(), before the PDO call, so
     * the trapped statement never executes while everything ahead of it already
     * has. That is exactly the shape of a real mid-flight death.
     */
    private bool $trapFired = false;

    private string $trapNeedle = '';

    private function dieBefore(string $sqlNeedle): void
    {
        $this->trapFired  = false;
        $this->trapNeedle = $sqlNeedle;

        DB::connection()->beforeExecuting(function ($query) use ($sqlNeedle) {
            if (!$this->trapFired && str_contains($query, $sqlNeedle)) {
                $this->trapFired = true;

                throw new \RuntimeException('QA: the request died immediately before: ' . $sqlNeedle);
            }
        });
    }

    /**
     * For the paths that swallow their own exception: a green "nothing was
     * delivered and nothing was charged" is worth nothing unless the statement
     * the trap guards was actually reached.
     */
    private function assertTrapFired(): void
    {
        $this->assertTrue(
            $this->trapFired,
            'The seam never fired on `' . $this->trapNeedle . '`: the call returned before the '
            . 'charge, so this test proved nothing about the transaction.'
        );
    }

    /** @return \Throwable|null whatever the call died with, or null if it returned */
    private function catchIt(callable $call): ?\Throwable
    {
        try {
            $call();
        } catch (\Throwable $e) {
            return $e;
        }

        return null;
    }

    private function coins(User $user): int
    {
        return (int) DB::table('users')->where('id', $user->id)->value('coin_balance');
    }

    private function ware(int $price, int $expire = 30): int
    {
        return (int) DB::table('wares')->insertGetId([
            'name'       => 'QA-TXN-WARE',
            'type'       => 5,
            'get_type'   => 4,
            'enable'     => 1,
            'price'      => $price,
            'expire'     => $expire,
            'num'        => 1,
            'exp'        => 0,
            'level'      => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Extending a pack the buyer already owns, killed on the charge.
     *
     * Before the fix the pack was extended by 60 days, the charge then failed,
     * and buyWares() returned 400 "fail" - so the item was handed over for free
     * and the product reported the opposite of what happened.
     */
    public function test_extending_a_pack_that_dies_on_the_charge_does_not_extend_it(): void
    {
        $buyer  = $this->makeUser(['coin_balance' => 100000]);
        $wareId = $this->ware(price: 700, expire: 30);

        $expireAt = now()->addDays(10)->timestamp;
        $packId   = (int) DB::table('packs')->insertGetId([
            'user_id'    => $buyer->id,
            'type'       => 5,
            'get_type'   => 4,
            'target_id'  => $wareId,
            'num'        => 1,
            'expire'     => $expireAt,
            'price'      => 700,
            'is_read'    => 1,
            'use_num'    => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // The coin debit inside service(). The needle follows the statement:
        // it used to be decrement()'s "`coin_balance` = `coin_balance` -", and the charge is now a
        // conditional raw UPDATE (UserRepository::decrementUserCoins), so the
        // seam matches that one instead. Nothing else in this path emits it.
        $this->dieBefore('coin_balance = COALESCE(coin_balance, 0) -');

        $this->catchIt(fn () => app(MallService::class)->buyWares($buyer, $wareId, 2));

        // buyWares() catches its own exception and RETURNS a 400 body, so
        // catchIt() is null here even when the request died exactly where it
        // was meant to - the assertNotNull() the other six paths use cannot be
        // reused. It also returns early, before any money, on item-not-found,
        // the VIP gate and insufficient balance: if the fixture ever stops being
        // purchasable nothing is extended and nothing is charged, and every
        // assertion below passes on the UNFIXED code too. Assert the trap fired.
        $this->assertTrapFired();

        $this->assertSame(
            $expireAt,
            (int) DB::table('packs')->where('id', $packId)->value('expire'),
            'The pack must not have been extended by a purchase that was never paid for. '
            . 'Before the fix it gained 60 days (2 x 30) for nothing and the API said "fail".'
        );

        $this->assertSame(
            1,
            (int) DB::table('packs')->where('id', $packId)->value('num'),
            'The quantity must not have grown either.'
        );

        $this->assertSame(100000, $this->coins($buyer), 'And no coins moved, correctly - the charge is what failed.');
    }

    /**
     * The other branch of the same purchase: a buyer who does NOT already own
     * the item. It had the identical bug one `else` away, so fixing only the
     * repeat-purchase branch would have left the first purchase broken.
     */
    public function test_a_first_pack_purchase_that_dies_on_the_charge_creates_no_pack(): void
    {
        $buyer  = $this->makeUser(['coin_balance' => 100000]);
        $wareId = $this->ware(price: 1500, expire: 30);

        $this->dieBefore('coin_balance = COALESCE(coin_balance, 0) -');

        $this->catchIt(fn () => app(MallService::class)->buyWares($buyer, $wareId, 1));

        $this->assertTrapFired();

        $this->assertSame(
            0,
            (int) DB::table('packs')->where('user_id', $buyer->id)->where('target_id', $wareId)->count(),
            'A pack that was never paid for must not exist. Before the fix the buyer owned a '
            . '1500-coin item for free and read "fail" while doing it.'
        );

        $this->assertSame(100000, $this->coins($buyer), 'No coins moved.');
    }
}
