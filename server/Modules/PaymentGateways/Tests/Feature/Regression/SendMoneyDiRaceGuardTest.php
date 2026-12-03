<?php

namespace Modules\PaymentGateways\Tests\Feature\Regression;

use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

use Modules\Wallet\Entities\Charge;
use App\Models\User;
use Modules\PaymentGateways\Services\ChargeRepoService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * HIGH-2 - Shipping-agency owner "coin printing" guard for sendMoney. Since 2026-11-21 (owner: a wallet spends its own balance only) sendMoney spends the
 * AGENCY's coins (agencies.coins, under the agency row lock), not the owner's users.coin_balance: the guard below is the same, on the agency row.
 *
 * Target:
 *   Modules/PaymentGateways/Services/ChargeRepoService.php::sendMoney
 *
 * The bug (pre-2026-08-31)
 * ------------------------
 * A shipping-agency owner transfers coins (users.coin_balance) to a user. The coin_balance column
 * is signed and the ONLY balance check lived in the controller, unlocked. Two
 * concurrent sends both read the pre-debit coin_balance, both passed, and both cut — coin_balance
 * goes negative, receiver credited twice: coins printed.
 *
 * The fix
 * -------
 * sendMoney now wraps the debit in DB::transaction: it locks the sender row
 * (lockForUpdate), re-checks coin_balance >= count UNDER THE LOCK, throws
 * 'balance not enough' otherwise, then decrements coin_balance atomically in the same
 * transaction that credits the receiver. There is no outer service-level check,
 * so this under-lock re-check is the sole guard.
 *
 * Runs against real MySQL (see RegressionTestCase).
 */
class SendMoneyDiRaceGuardTest extends AgencyRegressionTestCase
{
    private const RATE = 50;

    protected function setUp(): void
    {
        parent::setUp();

        if (!Schema::hasTable('charges')) {
            $this->markTestSkipped('required table `charges` missing in the test DB.');
        }

        $key = 'withdrawal_rate_user_to_user';
        Cache::forget($key);
        DB::table('settings')->updateOrInsert(
            ['key' => $key],
            ['value' => (string) self::RATE, 'updated_at' => now(), 'created_at' => now()]
        );
        Cache::forever($key, (string) self::RATE);
    }

    protected function tearDown(): void
    {
        Cache::forget('withdrawal_rate_user_to_user');
        parent::tearDown();
    }

    /** @return array{0:User,1:int} [senderOwner, shippingAgencyId] whose agency holds $coinBalance coins (the owner holds none of his own) */
    private function makeSenderOwner(int $coinBalance): array
    {
        $owner = $this->makeUser(['coin_balance' => 0, 'earnings_transfer_enabled' => 0]);
        $agencyId = $this->insertAgency([
            'app_owner_id' => $owner->id,
            'type'         => 2,
            'status'       => 1,
            'is_frozen'    => 0,
            'coins'        => $coinBalance,
            'country_id'   => $this->sharedCountryId(),
        ]);

        return [$owner->fresh(), $agencyId];
    }

    /** a person a transfer can name: with the special-id add-on the typed number is matched against users.uid, which a factory user does not carry */
    private function named(User $user): User
    {
        if (Schema::hasColumn('users', 'uid')) {
            DB::table('users')->where('id', $user->id)->update(['uid' => (string) $user->id]);
        }

        return $user->fresh();
    }

    private function agencyCoins(int $agencyId): int
    {
        return (int) DB::table('agencies')->where('id', $agencyId)->value('coins');
    }

    private function coinBalance(int $userId): int
    {
        return (int) DB::table('users')->where('id', $userId)->value('coin_balance');
    }

    // ---- tests -------------------------------------------------------------

    public function test_legit_send_debits_sender_and_credits_receiver(): void
    {
        [$sender, $agencyId] = $this->makeSenderOwner(1000);
        $receiver = $this->named($this->makeUser(['coin_balance' => 0]));
        Auth::login($sender);

        $service = app(ChargeRepoService::class);
        [$rcv, $chargeId] = $service->sendMoney($sender, $receiver->id, 300);

        $this->assertSame(700, $this->agencyCoins($agencyId), 'The agency coins dropped by exactly the sent amount.');
        $this->assertSame(300, $this->coinBalance($receiver->id), 'Receiver credited exactly the sent amount.');
        $this->assertNotNull($chargeId, 'A charge row must be written.');
        $this->assertSame(1, Charge::where('user_id', $receiver->id)->where('charger_type', 'agency')->count());
    }

    public function test_second_send_after_drain_is_refused(): void
    {
        [$sender, $agencyId] = $this->makeSenderOwner(300);
        $receiver = $this->named($this->makeUser(['coin_balance' => 0]));
        Auth::login($sender);

        $service = app(ChargeRepoService::class);
        $service->sendMoney($sender, $receiver->id, 300);
        $this->assertSame(0, $this->agencyCoins($agencyId));

        $threw = false;
        try {
            $service->sendMoney($sender->fresh(), $receiver->id, 300);
        } catch (\Throwable $e) {
            $threw = true;
            $this->assertStringContainsStringIgnoringCase('not enough', $e->getMessage());
        }
        $this->assertTrue($threw, 'A second send over drained coin_balance MUST throw.');

        $this->assertSame(0, $this->agencyCoins($agencyId), 'The agency coins never goes negative.');
        $this->assertSame(300, $this->coinBalance($receiver->id), 'Receiver not credited a second time.');
        $this->assertSame(1, Charge::where('user_id', $receiver->id)->where('charger_type', 'agency')->count());
    }

    public function test_repeated_sends_yield_exactly_one_success(): void
    {
        $x = 200;
        $attempts = 5;
        [$sender, $agencyId] = $this->makeSenderOwner($x);
        $receiver = $this->named($this->makeUser(['coin_balance' => 0]));
        Auth::login($sender);

        $service = app(ChargeRepoService::class);

        $successes = 0;
        for ($i = 0; $i < $attempts; $i++) {
            try {
                $service->sendMoney($sender->fresh(), $receiver->id, $x);
                $successes++;
            } catch (\Throwable $e) {
                // expected after the first
            }
            $this->assertGreaterThanOrEqual(0, $this->agencyCoins($agencyId),
                "The agency coins went negative on attempt {$i}: coins were minted.");
        }

        $this->assertSame(1, $successes, "Exactly one of {$attempts} sends may succeed (pre-fix: all {$attempts}).");
        $this->assertSame(0, $this->agencyCoins($agencyId));
        $this->assertSame($x, $this->coinBalance($receiver->id), 'Receiver credited exactly once.');
        $this->assertSame(1, Charge::where('user_id', $receiver->id)->where('charger_type', 'agency')->count());
    }

    public function test_send_over_balance_is_refused_and_nothing_moves(): void
    {
        [$sender, $agencyId] = $this->makeSenderOwner(100);
        $receiver = $this->named($this->makeUser(['coin_balance' => 0]));
        Auth::login($sender);

        $service = app(ChargeRepoService::class);

        $threw = false;
        try {
            $service->sendMoney($sender, $receiver->id, 101); // 101 > 100
        } catch (\Throwable $e) {
            $threw = true;
            $this->assertStringContainsStringIgnoringCase('not enough', $e->getMessage());
        }
        $this->assertTrue($threw, 'A send above coin_balance must be refused.');

        $this->assertSame(100, $this->agencyCoins($agencyId), 'The agency coins fully intact after refusal.');
        $this->assertSame(0, $this->coinBalance($receiver->id), 'A refused send mints no coin_balance.');
        $this->assertSame(0, Charge::where('user_id', $receiver->id)->where('charger_type', 'agency')->count());
    }
}
