<?php

namespace Modules\PaymentGateways\Tests\Feature;

use Modules\PaymentGateways\Entities\Coin;
use Modules\Wallet\Entities\CoinLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\TwoProcessRace;
use Tests\TestCase;

/**
 * MONEY. Two REAL processes at the same instant, committed rows (no transaction wrapper), against the way every gateway delivers coins:
 *  - the same callback twice (a gateway retry, a double redirect): the coins land once and the ledger has one line;
 *  - the same purchase reference confirmed twice (Google Play redelivery): same;
 *  - two DIFFERENT orders of the same buyer at the same instant: both land, nothing is lost (the balance moves by an atomic increment,
 *    never by "read the balance, add, write it back").
 * Needs the suite to be the only run on its database.
 */
class GatewayDeliveryRaceTest extends TestCase
{
    private const WORKER = 'Modules/Wallet/Tests/Support/gateway_race_worker.php';

    private array $users = [];
    private array $coins = [];
    private ?int $gatewayId = null;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs real row locks (MySQL/MariaDB).');
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->users as $id) {
            DB::table('user_coin_logs')->where('user_id', $id)->delete();
            DB::table('coin_logs')->where('user_id', $id)->delete();
            DB::table('users')->where('id', $id)->delete();
        }
        DB::table('coins')->whereIn('id', $this->coins)->delete();
        if ($this->gatewayId !== null) {
            DB::table('payment_gateways')->where('id', $this->gatewayId)->delete();
        }
        parent::tearDown();
    }

    private function buyer(int $coinBalance): User
    {
        $user = User::withoutEvents(fn () => User::create([
            'name' => 'race-' . Str::random(6),
            'email' => Str::uuid() . '@example.test',
            'uid' => (string) random_int(1_000_000, 9_999_999),
            'coin_balance' => $coinBalance,
        ]));
        $this->users[] = (int) $user->id;

        return $user;
    }

    private function pack(int $coins): Coin
    {
        $this->gatewayId ??= (int) DB::table('payment_gateways')->insertGetId(['title' => 'race gateway', 'photo' => 'x.png', 'created_at' => now(), 'updated_at' => now()]);
        $coin = Coin::create(['coin' => $coins, 'usd' => $coins / 100, 'payment_gateway_id' => $this->gatewayId]);
        $this->coins[] = (int) $coin->id;

        return $coin;
    }

    private function pendingOrder(User $user, int $coins, string $method = 'strip'): CoinLog
    {
        return CoinLog::create([
            'obtained_coins' => $coins, 'user_id' => $user->id, 'user_type' => User::class, 'method' => $method,
            'donor_id' => 0, 'donor_type' => 0, 'status' => 0, 'trx' => 'race-' . Str::random(14), 'paid_usd' => $coins / 100,
        ]);
    }

    private function balance(User $user): int
    {
        return (int) DB::table('users')->where('id', $user->id)->value('coin_balance');
    }

    private function lines(User $user): array
    {
        return DB::table('user_coin_logs')->where('user_id', $user->id)->where('type', 'payment')->orderBy('id')->get()->all();
    }

    /** @return list<string> the printed answers of the two sides */
    private function answers(array $round): array
    {
        foreach (['a', 'b'] as $side) {
            $this->assertFalse($round[$side]['timed_out'], "worker {$side} hung: " . $round[$side]['stderr']);
        }

        return [trim($round['a']['out']), trim($round['b']['out'])];
    }

    public function test_the_same_callback_twice_at_once_lands_the_coins_once(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $user = $this->buyer(500);
            $order = $this->pendingOrder($user, 1000);

            $rounds = TwoProcessRace::run(base_path(self::WORKER), ['webhook', $order->id, 'strip'], ['webhook', $order->id, 'strip'], rounds: 1, options: ['ready' => true]);
            $answers = $this->answers($rounds[0]);
            sort($answers);

            $this->assertSame(['already', 'credited'], $answers, 'exactly one of the two deliveries credits');
            $this->assertSame(1500, $this->balance($user), 'the coins landed once');
            $this->assertSame(1, (int) DB::table('coin_logs')->where('id', $order->id)->where('status', 1)->count());

            $lines = $this->lines($user);
            $this->assertCount(1, $lines, 'one ledger line for one order');
            $this->assertSame('gateway:' . $order->id, $lines[0]->idempotency_key, 'the line carries the key of its order');
            $this->assertSame(1000.0, (float) $lines[0]->amount);
            $this->assertSame(500.0, (float) $lines[0]->amount_before);
        }
    }

    public function test_the_same_purchase_reference_confirmed_twice_at_once_lands_the_coins_once(): void
    {
        $user = $this->buyer(0);
        $pack = $this->pack(2500);
        $reference = 'GPA.' . Str::random(16);

        $rounds = TwoProcessRace::run(base_path(self::WORKER), ['make', $reference, $pack->id, $user->id, 'google_pay'], ['make', $reference, $pack->id, $user->id, 'google_pay'], rounds: 1, options: ['ready' => true]);
        $answers = $this->answers($rounds[0]);
        sort($answers);

        $this->assertSame(['already', 'credited'], $answers);
        $this->assertSame(2500, $this->balance($user));
        $this->assertSame(1, (int) DB::table('coin_logs')->where('trx', $reference)->count());
        $this->assertCount(1, $this->lines($user));
    }

    public function test_two_different_orders_of_one_buyer_at_once_both_land_and_nothing_is_lost(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $user = $this->buyer(500);
            $first = $this->pendingOrder($user, 700);
            $second = $this->pendingOrder($user, 300);

            $rounds = TwoProcessRace::run(base_path(self::WORKER), ['webhook', $first->id, 'strip'], ['webhook', $second->id, 'strip'], rounds: 1, options: ['ready' => true]);
            $this->assertSame(['credited', 'credited'], $this->answers($rounds[0]));

            $this->assertSame(1500, $this->balance($user), 'the balance moved by both orders: no lost update');

            $lines = $this->lines($user);
            $this->assertCount(2, $lines);
            // the two lines chain: whichever went first started from 500, the other from what it left
            $befores = array_map(fn ($l) => (float) $l->amount_before, $lines);
            $afters = array_map(fn ($l) => (float) $l->amount_before + (float) $l->amount, $lines);
            $this->assertContains(500.0, $befores);
            $this->assertContains(1500.0, $afters, 'the last line ends on the final balance');
            $this->assertEqualsCanonicalizing([700.0, 300.0], array_map(fn ($l) => (float) $l->amount, $lines));
        }
    }

    public function test_the_stripe_browser_return_and_the_webhook_at_once_deliver_the_order_once_with_the_same_key(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $user = $this->buyer(500);
            $order = $this->pendingOrder($user, 1000, 'strip');

            $rounds = TwoProcessRace::run(base_path(self::WORKER), ['stripe_return', $order->id], ['webhook', $order->id, 'strip'], rounds: 1, options: ['ready' => true]);
            [$return, $webhook] = $this->answers($rounds[0]);

            // the return answers "paid" to the buyer whichever came first; the webhook says which of the two delivered
            $this->assertSame('credited', $return, 'the buyer is told it is paid');
            $this->assertContains($webhook, ['credited', 'already']);

            $this->assertSame(1500, $this->balance($user), 'the coins landed once, whichever path got there first');
            $lines = $this->lines($user);
            $this->assertCount(1, $lines, 'one ledger line: the return writes the ledger like the webhook');
            $this->assertSame('gateway:' . $order->id, $lines[0]->idempotency_key, 'both paths share the key of the order');
            $this->assertSame(1, (int) DB::table('coin_logs')->where('id', $order->id)->where('status', 1)->count());
        }
    }

    public function test_the_recharge_event_goes_out_once_per_landed_order(): void
    {
        $user = $this->buyer(0);
        $order = $this->pendingOrder($user, 400);
        $heard = [];
        \Illuminate\Support\Facades\Event::listen(\Modules\Wallet\Events\CoinsRecharged::class, function ($event) use (&$heard) {
            $heard[] = $event;
        });

        $delivery = new class {
            use \Modules\PaymentGateways\Traits\PaymentTrait;
        };
        $delivery->webhookPayment($order->id, 'strip');
        $delivery->webhookPayment($order->id, 'strip');

        $this->assertCount(1, $heard, 'a repeated callback is not a second recharge');
        $this->assertSame('gateway', $heard[0]->source);
        $this->assertSame((int) $user->id, $heard[0]->userId);
        $this->assertSame(400, (int) $heard[0]->amount);
        $this->assertSame('gateway:' . $order->id, $heard[0]->idempotencyKey);
    }
}
