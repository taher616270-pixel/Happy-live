<?php

namespace Modules\Mall\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use Modules\Mall\Services\PackService;
use App\Facades\CustomNotification;
use App\Http\Middleware\CheckLatestToken;
use App\Http\Middleware\UpdateLastSeen;
use App\Models\User;
use Modules\Mall\Models\Ware;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;

/**
 * voice-room/meow-live-backend#423: a store purchase is `qty` units, and `qty` units last `qty x the product's
 * duration` - on EVERY way the units arrive. Buying 3 of a 7-day frame while holding an unstarted one charged 300
 * and added 7 days instead of 21 (updatePackWithoutExpire() added one unit; so did the two paths that create a
 * pack, which stamped one unit's days on a pack holding `num` = 3).
 *
 * The owner's rules still hold around it: the duration starts at first use (a pack that has not been used carries
 * its `days`, never an `expire`), nothing is "forever", an over-long total is refused BEFORE any coin moves (never
 * clamped after the money is taken), and a special ID is one item.
 */
class PurchaseQuantityDurationTest extends RegressionTestCase
{
    use \Modules\Mall\Tests\Support\OpensTheWallet;

    use \Modules\Mall\Tests\Support\RequiresFeatures;

    protected array $needsFeatures = ['Mall'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWallet();

        Queue::fake();
        Http::fake(['*' => Http::response([], 200)]);
        CustomNotification::spy();

        \App\Facades\RedisService::swap(new class {
            public function __call($method, $arguments)
            {
                return null;
            }
        });

        DB::table('app_features')->updateOrInsert(['slug' => 'mall'], ['status' => 1]);
        $this->withoutMiddleware([CheckLatestToken::class, UpdateLastSeen::class]);
    }

    private function ware(int $expire = 7, array $extra = []): Ware
    {
        $id = (int) DB::table('wares')->insertGetId(array_merge([
            'name' => 'QA-423-' . uniqid(), 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => 4, 'get_type' => 4,
            'price' => 100, 'expire' => $expire, 'num' => 1, 'created_at' => now(), 'updated_at' => now(),
        ], $extra));

        return Ware::findOrFail($id);
    }

    private function pack(int $userId, int $wareId, array $x): int
    {
        return (int) DB::table('packs')->insertGetId(array_merge([
            'user_id' => $userId, 'type' => 4, 'get_type' => 4, 'target_id' => $wareId, 'num' => 1, 'days' => 7, 'expire' => null,
            'is_used' => 0, 'using' => 0, 'use_num' => 0, 'price' => 100, 'created_at' => now(), 'updated_at' => now(),
        ], $x));
    }

    private function packOf(int $userId, int $wareId): ?object
    {
        return DB::table('packs')->where('user_id', $userId)->where('target_id', $wareId)->orderByDesc('id')->first();
    }

    private function balance(User $user): int
    {
        return (int) DB::table('users')->where('id', $user->id)->value('coin_balance');
    }

    private function buy(User $buyer, Ware $ware, $qty)
    {
        Sanctum::actingAs($buyer);

        return $this->withHeaders(['Idempotency-Key' => uniqid('buy-', true)])->postJson('/api/mall/buy', ['ware_id' => $ware->id, 'qty' => $qty]);
    }

    private function send(User $sender, User $receiver, Ware $ware, $qty)
    {
        Sanctum::actingAs($sender);

        return $this->withHeaders(['Idempotency-Key' => uniqid('send-', true)])->postJson('/api/mall/send', ['ware_id' => $ware->id, 'to_id' => $receiver->id, 'qty' => $qty]);
    }

    private function daysLeft(object $pack): float
    {
        return ((int) $pack->expire - time()) / 86400;
    }

    // ------------------------------------------------------------------ the card: an unstarted pack extended by qty

    public function test_extending_an_unstarted_pack_by_three_adds_three_units_of_duration(): void
    {
        $buyer = $this->makeUser(['coin_balance' => 1000]);
        $ware = $this->ware(7);
        $this->pack($buyer->id, $ware->id, ['days' => 7, 'num' => 1]);

        $this->buy($buyer, $ware, 3)->assertOk();

        $pack = $this->packOf($buyer->id, $ware->id);
        $this->assertSame(700, $this->balance($buyer), 'paid 3 x 100');
        $this->assertSame(28, (int) $pack->days, '7 held + 3 x 7 bought - not 7 + 7');
        $this->assertSame(4, (int) $pack->num);
        $this->assertNull($pack->expire, 'the duration starts at first use');
    }

    public function test_the_extended_pack_lasts_what_was_paid_for_once_it_is_used(): void
    {
        $buyer = $this->makeUser(['coin_balance' => 1000]);
        $ware = $this->ware(7);
        $id = $this->pack($buyer->id, $ware->id, ['days' => 7]);
        $this->buy($buyer, $ware, 3)->assertOk();

        app(PackService::class)->usedPack($buyer, $id);

        $this->assertEqualsWithDelta(28, $this->daysLeft($this->packOf($buyer->id, $ware->id)), 0.01);
    }

    // ------------------------------------------------------------------ every other way the units arrive

    public function test_a_first_purchase_of_three_is_three_units_of_duration(): void
    {
        $buyer = $this->makeUser(['coin_balance' => 1000]);
        $ware = $this->ware(7);

        $this->buy($buyer, $ware, 3)->assertOk();

        $pack = $this->packOf($buyer->id, $ware->id);
        $this->assertSame(700, $this->balance($buyer));
        $this->assertSame(21, (int) $pack->days);
        $this->assertSame(3, (int) $pack->num);
        $this->assertNull($pack->expire);
    }

    public function test_a_purchase_over_a_running_pack_adds_three_units_to_its_end(): void
    {
        $buyer = $this->makeUser(['coin_balance' => 1000]);
        $ware = $this->ware(7);
        $this->pack($buyer->id, $ware->id, ['days' => 7, 'expire' => time() + 5 * 86400, 'is_used' => 1, 'using' => 1]);

        $this->buy($buyer, $ware, 3)->assertOk();

        $this->assertEqualsWithDelta(26, $this->daysLeft($this->packOf($buyer->id, $ware->id)), 0.01, '5 left + 3 x 7');
        $this->assertSame(700, $this->balance($buyer));
    }

    public function test_a_purchase_over_an_expired_pack_starts_a_new_pack_of_three_units(): void
    {
        $buyer = $this->makeUser(['coin_balance' => 1000]);
        $ware = $this->ware(7);
        $this->pack($buyer->id, $ware->id, ['days' => 7, 'expire' => time() - 86400, 'is_used' => 1]);

        $this->buy($buyer, $ware, 3)->assertOk();

        $pack = $this->packOf($buyer->id, $ware->id);
        $this->assertSame(21, (int) $pack->days);
        $this->assertSame(3, (int) $pack->num);
        $this->assertNull($pack->expire);
        $this->assertSame(1, DB::table('packs')->where('user_id', $buyer->id)->where('target_id', $ware->id)->whereNull('deleted_at')->count(), 'the expired row is replaced, not kept');
    }

    public function test_gifting_three_gives_the_receiver_three_units_in_every_state(): void
    {
        $ware = $this->ware(7);

        // no pack
        [$sender, $a] = [$this->makeUser(['coin_balance' => 1000]), $this->makeUser()];
        $this->send($sender, $a, $ware, 3)->assertOk();
        $this->assertSame(21, (int) $this->packOf($a->id, $ware->id)->days, 'a gift to someone with none');
        $this->assertSame(700, $this->balance($sender));

        // unstarted pack
        $b = $this->makeUser();
        $this->pack($b->id, $ware->id, ['days' => 7]);
        $this->send($sender, $b, $ware, 3)->assertOk();
        $this->assertSame(28, (int) $this->packOf($b->id, $ware->id)->days, 'a gift to someone holding an unstarted one');
        $this->assertSame(400, $this->balance($sender));

        // running pack
        $c = $this->makeUser();
        $this->pack($c->id, $ware->id, ['days' => 7, 'expire' => time() + 5 * 86400, 'is_used' => 1]);
        $this->send($sender, $c, $ware, 3)->assertOk();
        $this->assertEqualsWithDelta(26, $this->daysLeft($this->packOf($c->id, $ware->id)), 0.01, 'a gift to someone running one');
        $this->assertSame(100, $this->balance($sender));

        // expired pack
        $d = $this->makeUser();
        $this->pack($d->id, $ware->id, ['days' => 7, 'expire' => time() - 86400, 'is_used' => 1]);
        $this->send($this->makeUser(['coin_balance' => 1000]), $d, $ware, 3)->assertOk();
        $this->assertSame(21, (int) $this->packOf($d->id, $ware->id)->days, 'a gift over an expired one');
    }

    public function test_one_unit_is_still_one_unit(): void
    {
        $buyer = $this->makeUser(['coin_balance' => 1000]);
        $ware = $this->ware(7);

        $this->buy($buyer, $ware, 1)->assertOk();
        $this->assertSame(7, (int) $this->packOf($buyer->id, $ware->id)->days);

        $this->buy($buyer, $ware, 1)->assertOk();
        $this->assertSame(14, (int) $this->packOf($buyer->id, $ware->id)->days);
        $this->assertSame(800, $this->balance($buyer));
    }

    // ------------------------------------------------------------------ nothing is taken and then clamped

    public function test_a_total_past_the_ceiling_is_refused_before_any_coin_moves(): void
    {
        $max = \Modules\Mall\Support\PackDuration::purchaseMaxDays();
        $ware = $this->ware(intdiv($max, 15) + 1);     // x 15 is past what the column can hold

        // first purchase
        $buyer = $this->makeUser(['coin_balance' => 100000]);
        $this->buy($buyer, $ware, 15)->assertStatus(405);
        $this->assertSame(100000, $this->balance($buyer), 'first purchase');
        $this->assertNull($this->packOf($buyer->id, $ware->id));

        // an unstarted pack that this would push over (one unit would not: 3500 + 255 is the over-the-edge case, 3500 + 2 x 100 below is the quantity one)
        $held = $this->pack($buyer->id, $ware->id, ['days' => $max - 100]);
        $this->buy($buyer, $ware, 1)->assertStatus(405);
        $hundred = $this->ware(100);
        $heldHundred = $this->pack($buyer->id, $hundred->id, ['days' => $max - 150]);
        $this->buy($buyer, $hundred, 2)->assertStatus(405);       // +200: one unit would have fitted
        $this->assertSame($max - 150, (int) DB::table('packs')->where('id', $heldHundred)->value('days'));
        $this->assertSame($max - 100, (int) DB::table('packs')->where('id', $held)->value('days'));
        $this->assertSame(100000, $this->balance($buyer), 'unstarted pack');

        // a running pack
        $other = $this->makeUser(['coin_balance' => 100000]);
        $runningWare = $this->ware(100);
        $running = $this->pack($other->id, $runningWare->id, ['days' => 100, 'expire' => time() + ($max - 150) * 86400, 'is_used' => 1]);
        $before = (int) DB::table('packs')->where('id', $running)->value('expire');
        $this->buy($other, $runningWare, 3)->assertStatus(405);       // +300 days: one unit would have fitted
        $this->assertSame($before, (int) DB::table('packs')->where('id', $running)->value('expire'));
        $this->assertSame(100000, $this->balance($other), 'running pack');

        // a gift
        $sender = $this->makeUser(['coin_balance' => 100000]);
        $receiver = $this->makeUser();
        $this->send($sender, $receiver, $ware, 15)->assertStatus(405);
        $this->assertNull($this->packOf($receiver->id, $ware->id));
        $this->assertSame(100000, $this->balance($sender), 'gift');
    }

    public function test_a_first_purchase_that_exactly_reaches_the_ceiling_is_allowed_and_one_more_unit_is_not(): void
    {
        $ware = $this->ware(10);
        $max = \Modules\Mall\Support\PackDuration::purchaseMaxDays();
        $fits = intdiv($max, 10);
        $buyer = $this->makeUser(['coin_balance' => 100 * ($fits + 1)]);

        $this->buy($buyer, $ware, $fits + 1)->assertStatus(405);       // one unit past the column
        $this->assertNull($this->packOf($buyer->id, $ware->id));

        $this->buy($buyer, $ware, $fits)->assertOk();              // the most the column holds
        $this->assertSame($fits * 10, (int) $this->packOf($buyer->id, $ware->id)->days);
    }

    public function test_a_unstarted_pack_that_exactly_reaches_the_ceiling_is_allowed(): void
    {
        $buyer = $this->makeUser(['coin_balance' => 100000]);
        $ware = $this->ware(100);
        $this->pack($buyer->id, $ware->id, ['days' => \Modules\Mall\Support\PackDuration::purchaseMaxDays() - 100]);

        $this->buy($buyer, $ware, 1)->assertOk();

        $this->assertSame(\Modules\Mall\Support\PackDuration::purchaseMaxDays(), (int) $this->packOf($buyer->id, $ware->id)->days);
    }

    /** #1274: an unstarted pack is judged by the days the column has left TODAY, not the fixed typed limit that is already 5 days beyond it */
    public function test_an_unstarted_pack_is_not_extended_past_what_the_column_can_deliver_today(): void
    {
        $buyer = $this->makeUser(['coin_balance' => 100000]);
        $ware = $this->ware(100);
        $this->pack($buyer->id, $ware->id, ['days' => \Modules\Mall\Support\PackDuration::purchaseMaxDays() - 99]);
        $balance = $this->balance($buyer);

        $this->buy($buyer, $ware, 1)->assertStatus(405);

        $this->assertSame($balance, $this->balance($buyer), 'refused before any coin moves');
        $this->assertSame(\Modules\Mall\Support\PackDuration::purchaseMaxDays() - 99, (int) $this->packOf($buyer->id, $ware->id)->days);
        $this->assertLessThan(\App\Support\DayCount::maxDays(), \Modules\Mall\Support\PackDuration::purchaseMaxDays() - 99 + 100, 'the fixed limit alone would have let this through');
    }

    /** #1274 (owner): a product kept at the longest duration is the for-life product: one unit is delivered to the column's last second, two are refused before any coin moves */
    public function test_the_for_life_product_sells_one_unit_to_the_horizon_and_two_units_are_refused(): void
    {
        $ware = $this->ware(\App\Support\DayCount::maxDays());
        $buyer = $this->makeUser(['coin_balance' => 100000]);

        $refused = $this->buy($buyer, $ware, 2);
        $this->assertSame(405, $refused->getStatusCode());
        $this->assertStringContainsString('smaller quantity', (string) $refused->getContent());
        $this->assertSame(100000, $this->balance($buyer), 'two units: nothing charged');
        $this->assertNull($this->packOf($buyer->id, $ware->id));

        $this->buy($buyer, $ware, 1)->assertOk();
        $this->assertSame(99900, $this->balance($buyer));
        $pack = \Modules\Mall\Models\Pack::findOrFail($this->packOf($buyer->id, $ware->id)->id);
        $this->assertSame(\App\Support\DayCount::maxDays(), (int) $pack->days);

        app(\Modules\Mall\Services\Wear\WearService::class)->wear($buyer, $pack, \Modules\Mall\Services\Wear\WearSource::fromReceiveType('not-sending'), false);
        $this->assertSame(\App\Support\DayCount::horizon(), (int) DB::table('packs')->where('id', $pack->id)->value('expire'), 'worn: it ends at the last second the column holds');

        $again = $this->buy($buyer, $ware, 1);
        $this->assertSame(99900, $this->balance($buyer), 'a second unit on top of the lifetime pack is not sold: ' . $again->getContent());
    }

    /** a single unit that is merely long (not the for-life product) and passes the horizon is refused, and the message does not tell to buy fewer */
    public function test_one_long_unit_past_the_horizon_is_refused_without_asking_to_buy_a_smaller_quantity(): void
    {
        $ware = $this->ware(\Modules\Mall\Support\PackDuration::purchaseMaxDays() + 1);
        $buyer = $this->makeUser(['coin_balance' => 100000]);

        $response = $this->buy($buyer, $ware, 1);

        $this->assertSame(405, $response->getStatusCode());
        $this->assertStringNotContainsString('smaller quantity', (string) $response->getContent());
        $this->assertSame(100000, $this->balance($buyer));
    }

    public function test_a_quantity_too_big_to_compute_is_refused_in_every_state_without_a_500(): void
    {
        // a free product too: no price to stop it, so the day count is the only guard (it overflowed an int and answered 500)
        $overSeven = (string) (intdiv(\Modules\Mall\Support\PackDuration::purchaseMaxDays(), 7) + 1);
        foreach ([0, 100] as $price) {
            foreach (['none', 'unstarted', 'running', 'expired'] as $state) {
                foreach (['9223372036854775807', '4611686018427387904', $overSeven] as $qty) {
                    $buyer = $this->makeUser(['coin_balance' => 10 ** 15]);
                    $ware = $this->ware(7, ['price' => $price]);
                    $packId = match ($state) {
                        'unstarted' => $this->pack($buyer->id, $ware->id, ['days' => 7]),
                        'running' => $this->pack($buyer->id, $ware->id, ['days' => 7, 'expire' => time() + 5 * 86400, 'is_used' => 1]),
                        'expired' => $this->pack($buyer->id, $ware->id, ['days' => 7, 'expire' => time() - 86400, 'is_used' => 1]),
                        default => null,
                    };
                    $before = $packId ? (array) DB::table('packs')->where('id', $packId)->first() : null;

                    $status = $this->buy($buyer, $ware, $qty)->getStatusCode();

                    $why = "price {$price}, {$state} pack, qty {$qty}";
                    $this->assertSame(405, $status, "{$why}: answered {$status}");
                    $this->assertSame(10 ** 15, $this->balance($buyer), "{$why}: coins moved");
                    $this->assertSame($before, $packId ? (array) DB::table('packs')->where('id', $packId)->first() : null, "{$why}: the pack changed");
                    $this->assertSame($packId ? 1 : 0, DB::table('packs')->where('user_id', $buyer->id)->where('target_id', $ware->id)->whereNull('deleted_at')->count(), "{$why}: a pack was created");
                }
            }
        }
    }

    // ------------------------------------------------------------------ the quantity itself

    public function test_a_quantity_that_is_not_a_whole_positive_number_charges_nothing_and_grants_nothing(): void
    {
        $buyer = $this->makeUser(['coin_balance' => 1000]);
        $ware = $this->ware(7);

        foreach ([-3, '-3', 2.5, '2.5', 'abc', ['3']] as $qty) {
            $status = $this->buy($buyer, $ware, $qty)->getStatusCode();

            $this->assertContains($status, [402, 405, 422], 'qty ' . json_encode($qty) . " answered {$status}");
            $this->assertSame(1000, $this->balance($buyer), 'qty ' . json_encode($qty) . ' moved coins');
            $this->assertNull($this->packOf($buyer->id, $ware->id), 'qty ' . json_encode($qty) . ' granted something');
        }

        // an absent quantity is one unit, as it has always been
        $this->buy($buyer, $ware, null)->assertOk();
        $this->assertSame(900, $this->balance($buyer));
        $this->assertSame(7, (int) $this->packOf($buyer->id, $ware->id)->days);
    }

    public function test_what_the_pack_records_as_paid_matches_the_charge_and_the_units(): void
    {
        $buyer = $this->makeUser(['coin_balance' => 1000]);
        $ware = $this->ware(7);
        $this->pack($buyer->id, $ware->id, ['days' => 7, 'num' => 1, 'price' => 100]);

        $this->buy($buyer, $ware, 3)->assertOk();

        $pack = $this->packOf($buyer->id, $ware->id);
        $this->assertSame(300, 1000 - $this->balance($buyer), 'the coins that left');
        $this->assertSame(400, (int) $pack->price, 'held 100 + paid 300');
        $this->assertSame(4, (int) $pack->num, 'the units');
        $this->assertSame(4 * 7, (int) $pack->days, 'the days those units are worth');
    }

    // ------------------------------------------------------------------ the owner's other rules still hold

    public function test_a_product_with_no_duration_is_still_not_for_sale(): void
    {
        $buyer = $this->makeUser(['coin_balance' => 1000]);
        $id = (int) DB::table('wares')->insertGetId([
            'name' => 'QA-423-nodur', 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => 4, 'get_type' => 4,
            'price' => 100, 'expire' => 0, 'num' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->buy($buyer, Ware::findOrFail($id), 3)->assertStatus(404);
        $this->assertSame(1000, $this->balance($buyer));
    }

    public function test_the_helpers_agree_with_the_rule(): void
    {
        $ware = $this->ware(7);

        $this->assertSame(21, \Modules\Mall\Support\PackDuration::wareDaysFor($ware, 3));
        $this->assertTrue(\Modules\Mall\Support\PackDuration::wareQuantityFits($ware, intdiv(\Modules\Mall\Support\PackDuration::purchaseMaxDays(), 7)));
        $this->assertFalse(\Modules\Mall\Support\PackDuration::wareQuantityFits($ware, intdiv(\Modules\Mall\Support\PackDuration::purchaseMaxDays(), 7) + 1));
        $this->assertSame(3, \Modules\Mall\Support\PackDuration::wholeQuantity('3'));
        $this->assertSame(3, \Modules\Mall\Support\PackDuration::wholeQuantity(3.0));
        foreach ([0, -1, 2.5, '2.5', 'x', null, [], true] as $bad) {
            $this->assertNull(\Modules\Mall\Support\PackDuration::wholeQuantity($bad), json_encode($bad));
        }
    }
}
