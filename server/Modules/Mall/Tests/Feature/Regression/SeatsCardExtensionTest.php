<?php

namespace Modules\Mall\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use App\Domain\Repositories\UserRepository;
use App\Http\Middleware\CheckLatestToken;
use App\Http\Middleware\UpdateLastSeen;
use App\Models\User;
use Illuminate\Support\Facades\DB;


/**
 * Renewing the CP seats card (POST /api/buy-sets) used to SET `expire` to now + the card's duration, whatever the
 * card still had: with 100 days left and 30 paid for, the card ended up at 30 - the buyer paid for a renewal and lost
 * 70 days. A renewal ADDS: the end of a running card moves out by the card's duration; an expired card starts again
 * from now. The duration is the product's own (set in the panel), bounded, and a permanent card stays permanent.
 *
 * A seats card has no "use" step (nothing starts it later: the seats are read from a pack whose expire is 0 or in the
 * future), so a card that has not started - expire NULL, days held - is started by the purchase, with the days it was
 * already holding plus the days just bought.
 */
class SeatsCardExtensionTest extends RegressionTestCase
{
    use \Modules\Mall\Tests\Support\OpensTheWallet;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWallet();
        \Illuminate\Support\Facades\Queue::fake();
        \Illuminate\Support\Facades\Http::fake();
        DB::table('app_features')->updateOrInsert(['slug' => 'mall'], ['status' => 1]);
        \App\Support\FeatureSwitch::flush();
    }

    private function card(int $expire = 30, array $extra = []): int
    {
        return (int) DB::table('wares')->insertGetId(array_merge([
            'name' => 'QA-CP-' . uniqid(), 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => 100, 'get_type' => 4,
            'price' => 100, 'expire' => $expire, 'num' => 3, 'created_at' => now(), 'updated_at' => now(),
        ], $extra));
    }

    private function pack(int $userId, int $wareId, array $x): int
    {
        return (int) DB::table('packs')->insertGetId(array_merge([
            'user_id' => $userId, 'type' => 100, 'get_type' => 4, 'target_id' => $wareId, 'num' => 1, 'days' => 30,
            'expire' => time() + 100 * 86400, 'is_used' => 0, 'using' => 0, 'use_num' => 3, 'created_at' => now(), 'updated_at' => now(),
        ], $x));
    }

    /** the sale as the seats-card port answers it (the CP route turns each answer into a status: sold 200, over the days 405, anything else 422) */
    private function buy(User $user, int $wareId): object
    {
        $result = app(\Modules\Mall\Contracts\SeatCards::class)->sell($user, $wareId)['result'];

        return new class($result, $this) {
            public function __construct(private string $result, private $case) {}

            public function assertOk(): void
            {
                $this->case->assertSame(\Modules\Mall\Contracts\SeatCards::SOLD, $this->result);
            }

            public function assertStatus(int $status): void
            {
                $sold = $this->result === \Modules\Mall\Contracts\SeatCards::SOLD;
                $actual = $sold ? 200 : ($this->result === \Modules\Mall\Contracts\SeatCards::OVER_MAXIMUM_DURATION ? 405 : 422);
                $this->case->assertSame($status, $actual, 'the sale answered ' . $this->result);
            }
        };
    }

    private function row(int $packId): object
    {
        return DB::table('packs')->where('id', $packId)->first();
    }

    private function daysLeft(int $packId): float
    {
        return ((int) $this->row($packId)->expire - time()) / 86400;
    }

    private function balance(User $user): int
    {
        return (int) DB::table('users')->where('id', $user->id)->value('coin_balance');
    }

    // ------------------------------------------------------------------ the case from the report

    public function test_a_hundred_days_left_plus_thirty_paid_is_a_hundred_and_thirty(): void
    {
        $user = $this->makeUser(['coin_balance' => 1000]);
        $ware = $this->card(30);
        $pack = $this->pack($user->id, $ware, ['expire' => time() + 100 * 86400, 'use_num' => 3]);

        $this->buy($user, $ware)->assertOk();

        $this->assertEqualsWithDelta(130, $this->daysLeft($pack), 0.01, '100 left + 30 bought - not 30');
        $this->assertSame(900, $this->balance($user), 'one renewal, one price');
        $this->assertSame(6, (int) $this->row($pack)->use_num, 'a 3-seat product adds its 3 seats');
    }

    public function test_renewals_add_up(): void
    {
        $user = $this->makeUser(['coin_balance' => 1000]);
        $ware = $this->card(30);
        $pack = $this->pack($user->id, $ware, ['expire' => time() + 100 * 86400]);

        $this->buy($user, $ware)->assertOk();
        $this->buy($user, $ware)->assertOk();

        $this->assertEqualsWithDelta(160, $this->daysLeft($pack), 0.01);
        $this->assertSame(800, $this->balance($user));
    }

    public function test_the_length_comes_from_the_product_not_from_a_constant(): void
    {
        $user = $this->makeUser(['coin_balance' => 1000]);
        $ware = $this->card(45);
        $pack = $this->pack($user->id, $ware, ['expire' => time() + 10 * 86400]);

        $this->buy($user, $ware)->assertOk();

        $this->assertEqualsWithDelta(55, $this->daysLeft($pack), 0.01);
    }

    // ------------------------------------------------------------------ the other states

    public function test_an_expired_card_starts_again_from_now(): void
    {
        $user = $this->makeUser(['coin_balance' => 1000]);
        $ware = $this->card(30);
        $pack = $this->pack($user->id, $ware, ['expire' => time() - 5 * 86400]);

        $this->buy($user, $ware)->assertOk();

        $this->assertEqualsWithDelta(30, $this->daysLeft($pack), 0.01, 'the 5 expired days are not given back, and not counted');
        $this->assertSame(900, $this->balance($user));
    }

    public function test_a_permanent_card_stays_permanent(): void
    {
        $user = $this->makeUser(['coin_balance' => 1000]);
        $ware = $this->card(30);
        $pack = $this->pack($user->id, $ware, ['expire' => 0, 'use_num' => 3]);

        $this->buy($user, $ware)->assertOk();

        $this->assertSame(0, (int) $this->row($pack)->expire, 'a renewal must not turn a permanent card into one that ends');
        $this->assertSame(6, (int) $this->row($pack)->use_num);
    }

    public function test_a_card_that_has_not_started_is_started_by_the_purchase_with_the_days_it_held(): void
    {
        $user = $this->makeUser(['coin_balance' => 1000]);
        $ware = $this->card(30);
        $pack = $this->pack($user->id, $ware, ['expire' => null, 'days' => 10]);

        $this->buy($user, $ware)->assertOk();

        $this->assertEqualsWithDelta(40, $this->daysLeft($pack), 0.01, '10 held + 30 bought, starting now: nothing is lost');
        $this->assertSame(40, (int) $this->row($pack)->days);
    }

    public function test_a_card_that_has_not_started_and_holds_no_days_is_just_the_days_bought(): void
    {
        $user = $this->makeUser(['coin_balance' => 1000]);
        $ware = $this->card(30);
        $pack = $this->pack($user->id, $ware, ['expire' => null, 'days' => null]);

        $this->buy($user, $ware)->assertOk();

        $this->assertEqualsWithDelta(30, $this->daysLeft($pack), 0.01);
    }

    public function test_no_card_yet_creates_one_of_the_products_length(): void
    {
        $user = $this->makeUser(['coin_balance' => 1000]);
        $ware = $this->card(30);

        $this->buy($user, $ware)->assertOk();

        $pack = DB::table('packs')->where('user_id', $user->id)->where('target_id', $ware)->first();
        $this->assertNotNull($pack);
        $this->assertEqualsWithDelta(30, ((int) $pack->expire - time()) / 86400, 0.01);
        $this->assertSame(30, (int) $pack->days);
        $this->assertSame(900, $this->balance($user));
    }

    // ------------------------------------------------------------------ nothing is taken and then not given

    public function test_a_renewal_past_the_ceiling_is_refused_before_any_coin_moves(): void
    {
        $user = $this->makeUser(['coin_balance' => 1000]);
        $ware = $this->card(30);
        $pack = $this->pack($user->id, $ware, ['expire' => \App\Support\DayCount::horizon() - 10 * 86400]);
        $before = (int) $this->row($pack)->expire;

        $this->buy($user, $ware)->assertStatus(405);

        $this->assertSame($before, (int) $this->row($pack)->expire);
        $this->assertSame(1000, $this->balance($user));
        $this->assertSame(3, (int) $this->row($pack)->use_num, 'no seats either');
    }

    public function test_a_renewal_that_lands_exactly_on_the_ceiling_is_allowed(): void
    {
        $user = $this->makeUser(['coin_balance' => 1000]);
        $ware = $this->card(30);
        $pack = $this->pack($user->id, $ware, ['expire' => \App\Support\DayCount::horizon() - 30 * 86400]);

        $this->buy($user, $ware)->assertOk();

        $this->assertSame(\App\Support\DayCount::horizon(), (int) $this->row($pack)->expire);
    }

    public function test_a_product_without_a_duration_is_not_sold(): void
    {
        $user = $this->makeUser(['coin_balance' => 1000]);
        $ware = $this->card(0);
        $pack = $this->pack($user->id, $ware, ['expire' => time() + 100 * 86400]);
        $before = (int) $this->row($pack)->expire;

        $this->buy($user, $ware)->assertStatus(422);   // ware_not_found

        $this->assertSame($before, (int) $this->row($pack)->expire);
        $this->assertSame(1000, $this->balance($user));
    }

    public function test_without_the_coins_nothing_is_extended(): void
    {
        $user = $this->makeUser(['coin_balance' => 50]);
        $ware = $this->card(30);
        $pack = $this->pack($user->id, $ware, ['expire' => time() + 100 * 86400]);
        $before = (int) $this->row($pack)->expire;

        $this->buy($user, $ware);

        $this->assertSame($before, (int) $this->row($pack)->expire);
        $this->assertSame(50, $this->balance($user));
    }

    public function test_a_card_at_the_maximum_seats_renews_its_time_only_at_the_normal_price(): void
    {
        foreach (['running' => time() + 5 * 86400, 'expired' => time() - 86400, 'permanent' => 0] as $state => $expire) {
            $user = $this->makeUser(['coin_balance' => 1000]);
            $ware = $this->card(30, ['num' => 6]);
            $pack = $this->pack($user->id, $ware, ['use_num' => 15, 'expire' => $expire]);

            $this->buy($user, $ware)->assertOk();

            $this->assertSame(15, (int) $this->row($pack)->use_num, "{$state}: no seats over the maximum");
            $this->assertSame(900, $this->balance($user), "{$state}: the normal price");
            $expected = $state === 'permanent' ? 0 : ($state === 'running' ? 35 : 30);
            if ($state === 'permanent') {
                $this->assertSame(0, (int) $this->row($pack)->expire);
            } else {
                $this->assertEqualsWithDelta($expected, $this->daysLeft($pack), 0.01, "{$state}: the days still add");
            }
            $this->assertSame(1, DB::table('user_coin_logs')->where('user_id', $user->id)->count(), "{$state}: one ledger row");
        }
    }

    public function test_seats_that_would_pass_the_maximum_are_refused_before_any_coin_moves(): void
    {
        foreach ([[12, 6], [12, 9], [9, 9], [14, 3]] as [$held, $seats]) {
            $user = $this->makeUser(['coin_balance' => 1000]);
            $ware = $this->card(30, ['num' => $seats]);
            $pack = $this->pack($user->id, $ware, ['use_num' => $held, 'expire' => time() + 5 * 86400]);
            $before = (int) $this->row($pack)->expire;

            $this->buy($user, $ware)->assertStatus(422);

            $this->assertSame(1000, $this->balance($user), "{$held} + {$seats}: coins moved");
            $this->assertSame($held, (int) $this->row($pack)->use_num, "{$held} + {$seats}");
            $this->assertSame($before, (int) $this->row($pack)->expire, "{$held} + {$seats}: days added to a refused purchase");
            $this->assertSame(0, DB::table('user_coin_logs')->where('user_id', $user->id)->count(), "{$held} + {$seats}: a ledger row for a refusal");
        }
    }

    public function test_the_seats_refusal_happens_before_the_debit_is_even_attempted(): void
    {
        $user = $this->makeUser(['coin_balance' => 1000]);
        $ware = $this->card(30, ['num' => 6]);
        $this->pack($user->id, $ware, ['use_num' => 12, 'expire' => time() + 5 * 86400]);

        $this->app->bind(UserRepository::class, fn () => new class extends \Modules\Wallet\Repositories\UserCoinsRepository {
            public static int $debits = 0;

            public function decrementUserCoins($user, $coins)
            {
                self::$debits++;

                return parent::decrementUserCoins($user, $coins);
            }
        });

        $this->buy($user, $ware)->assertStatus(422);

        $this->assertSame(0, get_class(app(UserRepository::class))::$debits, 'the debit was attempted for seats that cannot be granted');
        $this->assertSame(1000, $this->balance($user));
    }

    public function test_seats_that_land_exactly_on_the_maximum_are_allowed(): void
    {
        $user = $this->makeUser(['coin_balance' => 1000]);
        $ware = $this->card(30, ['num' => 3]);
        $pack = $this->pack($user->id, $ware, ['use_num' => 12]);

        $this->buy($user, $ware)->assertOk();

        $this->assertSame(15, (int) $this->row($pack)->use_num);
    }

    public function test_every_purchase_and_renewal_writes_its_ledger_row(): void
    {
        $user = $this->makeUser(['coin_balance' => 1000]);
        $ware = $this->card(30);

        $this->buy($user, $ware)->assertOk();
        $this->buy($user, $ware)->assertOk();

        $rows = DB::table('user_coin_logs')->where('user_id', $user->id)->orderBy('id')->get();
        $this->assertCount(2, $rows);
        $this->assertEquals([-100, -100], $rows->pluck('amount')->map(fn ($v) => (float) $v)->all());
        $this->assertEquals([1000, 900], $rows->pluck('amount_before')->map(fn ($v) => (float) $v)->all(), 'the balance each time the coins left');
        $this->assertSame(['packs', 'packs'], $rows->pluck('sub_type')->all());
    }

    public function test_a_refused_purchase_writes_no_ledger_row(): void
    {
        $user = $this->makeUser(['coin_balance' => 50]);
        $ware = $this->card(30);

        $this->buy($user, $ware);

        $this->assertSame(0, DB::table('user_coin_logs')->where('user_id', $user->id)->count());
    }

    public function test_the_ceiling_refusal_is_before_the_debit_with_nothing_written(): void
    {
        $user = $this->makeUser(['coin_balance' => 1000]);
        $ware = $this->card(30);
        $pack = $this->pack($user->id, $ware, ['expire' => \App\Support\DayCount::horizon() - 10 * 86400]);

        $this->buy($user, $ware)->assertStatus(405);

        $this->assertSame(1000, $this->balance($user), 'balance unchanged');
        $this->assertSame(0, DB::table('user_coin_logs')->where('user_id', $user->id)->count(), 'no ledger row');
    }

    public function test_a_card_that_has_not_started_holding_more_days_than_the_ceiling_is_refused_not_reset(): void
    {
        $user = $this->makeUser(['coin_balance' => 1000]);
        $ware = $this->card(30);
        $pack = $this->pack($user->id, $ware, ['expire' => null, 'days' => \App\Support\DayCount::maxDays() + 1, 'is_used' => 0]);

        $this->buy($user, $ware)->assertStatus(405);

        $this->assertSame(1000, $this->balance($user));
        $this->assertNull($this->row($pack)->expire, 'still not started');
        $this->assertSame(\App\Support\DayCount::maxDays() + 1, (int) $this->row($pack)->days, 'its days are not replaced by the days bought');
    }

    /**
     * Two renewals at once: the second reads the card before the first has committed and, adding to what it read,
     * would write over it - two payments, one extension. The card is read again under lock inside the transaction.
     * Simulated by a debit that, as it runs, moves the card the way a renewal that committed in between would.
     */
    public function test_a_renewal_that_committed_in_between_is_not_overwritten(): void
    {
        $user = $this->makeUser(['coin_balance' => 1000]);
        $ware = $this->card(30);
        $pack = $this->pack($user->id, $ware, ['expire' => time() + 100 * 86400]);
        $inBetween = 30 * 86400;

        $this->app->bind(UserRepository::class, fn () => new class($pack, $inBetween) extends \Modules\Wallet\Repositories\UserCoinsRepository {
            public function __construct(private int $pack, private int $seconds)
            {
                parent::__construct();
            }

            public function decrementUserCoins($user, $coins)
            {
                $balance = parent::decrementUserCoins($user, $coins);
                DB::table('packs')->where('id', $this->pack)->update(['expire' => DB::raw('expire + ' . $this->seconds), 'use_num' => 6]);

                return $balance;
            }
        });

        $this->buy($user, $ware)->assertOk();

        $this->assertEqualsWithDelta(160, $this->daysLeft($pack), 0.01, '100 + the 30 that landed in between + this 30');
        $this->assertSame(9, (int) $this->row($pack)->use_num, 'the seats of both: the 6 the other left + these 3');
    }

    public static function changesInBetween(): array
    {
        return [
            'the seats nearly full in between' => [['use_num' => 14]],
            'the end moved to the ceiling in between' => [['expire' => \App\Support\DayCount::horizon() - 10 * 86400]],
        ];
    }

    /**
     * The same simulation for the two refusals found under lock: the debit is rolled back with them. (The change is
     * made inside the transaction, so it rolls back too: what is left is the card as it was before the request -
     * no seats and no days added, and the coins back.)
     *
     * @dataProvider changesInBetween
     */
    public function test_a_card_that_changed_in_between_into_a_refusal_costs_nothing(array $change): void
    {
        $user = $this->makeUser(['coin_balance' => 1000]);
        $ware = $this->card(30);
        $pack = $this->pack($user->id, $ware, ['expire' => time() + 100 * 86400, 'use_num' => 3]);

        $this->app->bind(UserRepository::class, fn () => new class($pack, $change) extends \Modules\Wallet\Repositories\UserCoinsRepository {
            public function __construct(private int $pack, private array $change)
            {
                parent::__construct();
            }

            public function decrementUserCoins($user, $coins)
            {
                $balance = parent::decrementUserCoins($user, $coins);
                DB::table('packs')->where('id', $this->pack)->update($this->change);

                return $balance;
            }
        });

        $this->buy($user, $ware);

        $this->assertSame(1000, $this->balance($user), 'the debit must roll back');
        $this->assertSame(3, (int) $this->row($pack)->use_num, 'no seats were added');
        $this->assertEqualsWithDelta(100, $this->daysLeft($pack), 0.01, 'no days were added');
    }

    public function test_the_helper_agrees_with_the_rule(): void
    {
        $now = 1_800_000_000;
        $day = 86400;

        $this->assertSame($now + 130 * $day, \Modules\Mall\Support\PackDuration::renewedExpire($now + 100 * $day, 30, 30, $now));
        $this->assertSame($now + 30 * $day, \Modules\Mall\Support\PackDuration::renewedExpire($now - 5 * $day, 30, 30, $now));
        $this->assertSame($now + 30 * $day, \Modules\Mall\Support\PackDuration::renewedExpire($now, 30, 30, $now), 'ending exactly now is over');
        $this->assertSame(0, \Modules\Mall\Support\PackDuration::renewedExpire(0, 30, 30, $now));
        $this->assertSame($now + 40 * $day, \Modules\Mall\Support\PackDuration::renewedExpire(null, 10, 30, $now));
        $this->assertSame($now + 30 * $day, \Modules\Mall\Support\PackDuration::renewedExpire(null, null, 30, $now));
        $this->assertSame($now + 30 * $day, \Modules\Mall\Support\PackDuration::renewedExpire(null, 'abc', 30, $now));
        $this->assertNull(\Modules\Mall\Support\PackDuration::renewedExpire(null, \App\Support\DayCount::maxDays() + 1, 30, $now), 'legacy days past the ceiling are refused, not reset');
        $this->assertNull(\Modules\Mall\Support\PackDuration::renewedExpire(null, (string) (\App\Support\DayCount::maxDays() + 1), 30, $now));
        $horizon = \App\Support\DayCount::horizon();
        $this->assertNull(\Modules\Mall\Support\PackDuration::renewedExpire($horizon - 10 * $day, 30, 30, $now), 'past the ceiling');
        $this->assertSame($horizon, \Modules\Mall\Support\PackDuration::renewedExpire($horizon - 30 * $day, 30, 30, $now), 'exactly on the ceiling (what the column can hold)');
        $this->assertNull(\Modules\Mall\Support\PackDuration::renewedExpire($horizon - 30 * $day + 1, 30, 30, $now), 'one second past it');
    }

    // ------------------------------------------------------------------ the seats are the PRODUCT's number

    public static function seatTiers(): array
    {
        return [[3], [6], [9], [12]];
    }

    /** @dataProvider seatTiers */
    public function test_a_first_purchase_gives_the_seats_the_product_says(int $seats): void
    {
        $user = $this->makeUser(['coin_balance' => 1000]);
        $ware = $this->card(30, ['num' => $seats]);

        $this->buy($user, $ware)->assertOk();

        $pack = DB::table('packs')->where('user_id', $user->id)->where('target_id', $ware)->first();
        $this->assertSame($seats, (int) $pack->use_num);
        $this->assertSame(1, (int) $pack->is_used, 'a card nobody uses later is used from the start');
        $this->assertSame(1, (int) $pack->using);
    }

    /** @dataProvider seatTiers */
    public function test_a_renewal_adds_the_seats_the_product_says_not_a_fixed_three(int $seats): void
    {
        $user = $this->makeUser(['coin_balance' => 1000]);
        $ware = $this->card(30, ['num' => $seats]);
        $pack = $this->pack($user->id, $ware, ['use_num' => 3]);

        $this->buy($user, $ware)->assertOk();

        $this->assertSame(3 + $seats, (int) $this->row($pack)->use_num, "a {$seats}-seat product adds {$seats} (the old code always added 3)");
        $this->assertSame(1, (int) $this->row($pack)->is_used);
        $this->assertSame(1, (int) $this->row($pack)->using);
    }

    public function test_a_product_whose_seats_number_is_not_a_tier_is_not_sold(): void
    {
        foreach ([0, 4, 7, 16] as $num) {
            $user = $this->makeUser(['coin_balance' => 1000]);
            $ware = $this->card(30, ['num' => $num]);

            $this->buy($user, $ware);

            $this->assertSame(1000, $this->balance($user), "num {$num}: coins moved");
            $this->assertSame(0, DB::table('packs')->where('user_id', $user->id)->count(), "num {$num}: a card was created");
        }
    }

    // ------------------------------------------------------------------ rewards and prizes: running at once, with the product's seats

    private function wareModel(int $id): \Modules\Mall\Models\Ware
    {
        return \Modules\Mall\Models\Ware::findOrFail($id);
    }

    /** every way a reward hands the card over */
    private function grants(): array
    {
        return [
            'addWareToUser' => fn ($u, $w, $days) => app(\Modules\Mall\Support\Packs\PackGrant::class)->addWareToUser($u, $w, $days, null, 'reward-test', 0),
            'addEvintsWareToUser' => fn ($u, $w, $days) => app(\Modules\Mall\Support\Packs\PackGrant::class)->addEvintsWareToUser($u, $w, $days, null, 'reward-test'),
        ];
    }

    public function test_a_card_given_as_a_reward_runs_at_once_with_the_products_seats(): void
    {
        foreach ($this->grants() as $name => $grant) {
            foreach ([3, 6, 9] as $seats) {
                $user = $this->makeUser();
                $ware = $this->card(30, ['num' => $seats]);

                $this->assertTrue((bool) $grant($user, $this->wareModel($ware), 30), "{$name} {$seats}");

                $pack = DB::table('packs')->where('user_id', $user->id)->where('target_id', $ware)->first();
                $this->assertNotNull($pack, "{$name} {$seats}: no card");
                $this->assertNotNull($pack->expire, "{$name} {$seats}: the card never starts (nothing uses it)");
                $this->assertEqualsWithDelta(30, ((int) $pack->expire - time()) / 86400, 0.01, "{$name} {$seats}");
                $this->assertSame($seats, (int) $pack->use_num, "{$name}: seats");
                $this->assertSame(1, (int) $pack->is_used, "{$name}: is_used");
                $this->assertSame(1, (int) $pack->using, "{$name}: using");
                // what the profile reads: a card that is permanent or not over
                $this->assertTrue(\Modules\Mall\Models\Pack::query()->where('user_id', $user->id)->where('type', 100)
                    ->where(fn ($q) => $q->where('expire', 0)->orWhere('expire', '>=', time()))->exists(), "{$name} {$seats}: the profile does not see it");
            }
        }
    }

    public function test_a_second_reward_card_adds_its_days_to_the_first_not_a_second_card(): void
    {
        foreach ($this->grants() as $name => $grant) {
            $user = $this->makeUser();
            $ware = $this->card(30, ['num' => 6]);

            $grant($user, $this->wareModel($ware), 30);
            $grant($user, $this->wareModel($ware), 30);

            $packs = DB::table('packs')->where('user_id', $user->id)->where('target_id', $ware)->get();
            $this->assertCount(1, $packs, "{$name}: one card per product");
            $this->assertEqualsWithDelta(60, ((int) $packs[0]->expire - time()) / 86400, 0.01, "{$name}: 30 + 30");
            $this->assertSame(12, (int) $packs[0]->use_num, "{$name}: 6 + 6");
        }
    }

    public function test_a_reward_card_past_the_maximum_seats_is_clamped_not_lost(): void
    {
        foreach ($this->grants() as $name => $grant) {
            $user = $this->makeUser();
            $ware = $this->card(30, ['num' => 9]);

            $this->assertTrue((bool) $grant($user, $this->wareModel($ware), 30), $name);
            $this->assertTrue((bool) $grant($user, $this->wareModel($ware), 30), "{$name}: the second one is not refused");

            $pack = DB::table('packs')->where('user_id', $user->id)->where('target_id', $ware)->first();
            $this->assertSame(15, (int) $pack->use_num, "{$name}: 9 + 9 is clamped to 15");
            $this->assertEqualsWithDelta(60, ((int) $pack->expire - time()) / 86400, 0.01, "{$name}: the days still add");
        }
    }

    public function test_a_reward_card_with_a_seats_number_that_is_not_a_tier_is_skipped(): void
    {
        foreach ($this->grants() as $name => $grant) {
            $user = $this->makeUser();
            $ware = $this->card(30, ['num' => 4]);

            $this->assertFalse((bool) $grant($user, $this->wareModel($ware), 30), $name);
            $this->assertSame(0, DB::table('packs')->where('user_id', $user->id)->count(), "{$name}: a card was written");
        }
    }

    public function test_other_rewards_are_still_unstarted_packs(): void
    {
        $user = $this->makeUser();
        $ware = $this->card(30, ['type' => 4, 'num' => 1]);

        app(\Modules\Mall\Support\Packs\PackGrant::class)->addWareToUser($user, $this->wareModel($ware), 30, null, 'reward-test', 0);

        $pack = DB::table('packs')->where('user_id', $user->id)->where('target_id', $ware)->first();
        $this->assertNull($pack->expire, 'a frame / entrance still starts at first use');
        $this->assertSame(0, (int) $pack->use_num);
    }
}
