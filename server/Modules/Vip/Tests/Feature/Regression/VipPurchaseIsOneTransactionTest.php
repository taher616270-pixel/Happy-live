<?php

declare(strict_types=1);

namespace Modules\Vip\Tests\Feature\Regression;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Vip\Services\Api\VipService;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * The VIP's part of "six paid paths that took the money in one statement and delivered the thing in another" (moved here from the family's
 * SixMoneyPathsAreOneTransactionTest). buyVip() - routed at POST /vips/buyVip - took the coins and wrote the grant as independent statements, so a
 * request that died between them (a lock-wait timeout, a deadlock, a worker killed) kept the charge. It is also the only one that could lose the money
 * with the API still answering 201 Done: VipCommon::createUserVip() catches every throwable and returns false, and the caller never read the false.
 *
 * Each test kills the request immediately before the grant's INSERT and then reads the balance and the rows.
 */
final class VipPurchaseIsOneTransactionTest extends RegressionTestCase
{
    private bool $trapFired = false;

    private function dieBefore(string $sqlNeedle): void
    {
        $this->trapFired = false;

        DB::connection()->beforeExecuting(function ($query) use ($sqlNeedle) {
            if (! $this->trapFired && str_contains($query, $sqlNeedle)) {
                $this->trapFired = true;

                throw new \RuntimeException('QA: the request died immediately before: ' . $sqlNeedle);
            }
        });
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

    private function coins(User $user): int
    {
        return (int) DB::table('users')->where('id', $user->id)->value('coin_balance');
    }

    private function request(array $payload, User $actor): Request
    {
        $request = Request::create('/', 'POST', $payload);
        $request->setUserResolver(fn () => $actor);

        return $request;
    }

    private function oVip(int $price): int
    {
        return (int) DB::table('o_vips')->insertGetId([
            'name' => 'QA-TXN-VIP', 'level' => random_int(100000, 999999), 'price' => $price, 'expire' => 30, 'img' => 'qa/vip.png',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function vipCount(User $user): int
    {
        return (int) DB::table('users_vips')->where('user_id', $user->id)->count();
    }

    public function test_a_vip_purchase_that_dies_on_the_grant_takes_no_coins(): void
    {
        $buyer = $this->makeUser(['coin_balance' => 100000]);
        $vipId = $this->oVip(5000);

        $this->dieBefore('insert into `users_vips`');

        $died = $this->catchIt(fn () => app(VipService::class)->buyVip(
            $this->request(['vip_id' => $vipId, 'qty' => 1, 'type' => 0], $buyer)
        ));

        $this->assertTrue($this->trapFired, 'the seam never fired: the call returned before the grant, so this proved nothing about the transaction');
        $this->assertSame(100000, $this->coins($buyer), 'the buyer must still have all 100000 coins; before the fix he had 95000 and no VIP');
        $this->assertNotNull($died, 'a purchase that granted nothing must fail, not answer 201 Done over 5000 vanished coins');
        $this->assertSame(0, $this->vipCount($buyer), 'no VIP was granted, so none may be recorded');
        $this->assertSame(0, (int) DB::table('user_coin_logs')->where('user_id', $buyer->id)->count(), 'a coin log row is a claim that coins moved; none did');
    }

    public function test_a_gifted_vip_that_dies_on_the_grant_takes_no_coins_from_the_sender(): void
    {
        $sender = $this->makeUser(['coin_balance' => 100000]);
        $target = $this->makeUser(['phone' => '01000000077']);
        $vipId = $this->oVip(3000);

        $this->dieBefore('insert into `users_vips`');

        $died = $this->catchIt(fn () => app(VipService::class)->buyVip(
            $this->request(['vip_id' => $vipId, 'qty' => 3, 'type' => 1, 'to_user_id' => $target->id], $sender)
        ));

        $this->assertTrue($this->trapFired, 'the seam never fired: the call returned before the grant');
        $this->assertSame(100000, $this->coins($sender), 'the sender must still have all 100000 coins; before the fix 9000 (3000 x 3) were gone and no VIP existed on either account');
        $this->assertNotNull($died, 'a gift that granted nothing must fail, not return quietly');
        $this->assertSame(0, $this->vipCount($sender), 'no VIP row on the sender');
        $this->assertSame(0, $this->vipCount($target), 'no VIP row on the target either');
    }
}
