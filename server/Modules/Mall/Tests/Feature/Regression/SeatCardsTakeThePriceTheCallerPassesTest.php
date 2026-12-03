<?php

namespace Modules\Mall\Tests\Feature\Regression;

use Illuminate\Support\Facades\DB;
use Modules\Mall\Contracts\SeatCards;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * The couples feature sells its couple-slots card at its own setting: SeatCards::held / sell take an optional price that wins over the product's.
 * Null is today's behaviour. The refusal of a level-locked card, of a zero price and of a short balance all judge the price that is charged.
 * The couple-slots card product is added by a migration when the server has none, once.
 */
#[\PHPUnit\Framework\Attributes\Group('needs:Wallet')]
class SeatCardsTakeThePriceTheCallerPassesTest extends RegressionTestCase
{
    use \Modules\Mall\Tests\Support\OpensTheWallet;

    private const MIGRATION = __DIR__ . '/../../../Database/Migrations/2026_11_16_120000_add_the_couple_slots_card_product_when_there_is_none.php';

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWallet();
        DB::table('app_features')->updateOrInsert(['slug' => 'mall'], ['status' => 1]);
        \App\Support\FeatureSwitch::flush();
        DB::table('wares')->where('type', 100)->delete();
    }

    private function card(int $price = 100, array $extra = []): int
    {
        return (int) DB::table('wares')->insertGetId(array_merge([
            'name' => 'QA-card-' . uniqid(), 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => 100, 'get_type' => 100,
            'price' => $price, 'expire' => 30, 'num' => 6, 'created_at' => now(), 'updated_at' => now(),
        ], $extra));
    }

    private function coins(int $userId): int
    {
        return (int) DB::table('users')->where('id', $userId)->value('coin_balance');
    }

    private function shop(): SeatCards
    {
        return app(SeatCards::class);
    }

    public function test_no_price_charges_the_product_price_as_before(): void
    {
        $id = $this->card(100);
        $user = $this->makeUser(['coin_balance' => 1000]);

        $this->assertSame(SeatCards::SOLD, $this->shop()->sell($user, $id)['result']);

        $this->assertSame(900, $this->coins($user->id));
    }

    public function test_a_price_passed_in_is_what_is_charged_and_what_is_asked_of_a_short_balance(): void
    {
        $id = $this->card(100);
        $user = $this->makeUser(['coin_balance' => 1000]);

        $this->assertSame(SeatCards::SOLD, $this->shop()->sell($user, $id, 350)['result']);
        $this->assertSame(650, $this->coins($user->id));

        $short = $this->makeUser(['coin_balance' => 200]);
        $answer = $this->shop()->sell($short, $id, 350);
        $this->assertSame(SeatCards::NOT_ENOUGH_COINS, $answer['result']);
        $this->assertSame(350, $answer['required']);
        $this->assertSame(200, $this->coins($short->id));
        $this->assertSame(0, DB::table('packs')->where('user_id', $short->id)->count());
    }

    public function test_a_price_passed_in_sells_a_card_whose_own_price_is_zero_and_zero_is_not_sold(): void
    {
        $id = $this->card(0);
        $user = $this->makeUser(['coin_balance' => 1000]);

        $this->assertSame(SeatCards::NO_SUCH_PRODUCT, $this->shop()->sell($user, $id)['result']);
        $this->assertSame(SeatCards::NO_SUCH_PRODUCT, $this->shop()->sell($user, $id, 0)['result']);
        $this->assertSame(SeatCards::SOLD, $this->shop()->sell($user, $id, 40)['result']);
        $this->assertSame(960, $this->coins($user->id));
    }

    public function test_the_level_gate_still_comes_first_with_a_price_passed_in(): void
    {
        \App\Support\UserPayload::register('membership_held', 'vip', fn () => false);
        $id = $this->card(100, ['level' => 3]);
        $user = $this->makeUser(['coin_balance' => 1000]);

        $this->assertSame(SeatCards::LEVEL_REQUIRED, $this->shop()->sell($user, $id, 10)['result']);
        $this->assertSame(1000, $this->coins($user->id));
    }

    public function test_the_card_on_offer_shows_the_price_passed_in(): void
    {
        $id = $this->card(100);
        $user = $this->makeUser();

        $this->assertSame(100, $this->shop()->held($user->id)['product']['price']);
        $this->assertSame(['id' => $id, 'price' => 250, 'num' => 6], $this->shop()->held($user->id, 250)['product']);
    }

    public function test_a_price_passed_in_is_not_the_price_of_any_other_product(): void
    {
        $offered = $this->card(5000, ['num' => 6]);
        $bigger = $this->card(9000, ['num' => 15, 'expire' => 3650]);
        $user = $this->makeUser(['coin_balance' => 20000]);

        $this->assertSame($offered, $this->shop()->held($user->id, 5000)['product']['id']);
        $this->assertSame(SeatCards::NO_SUCH_PRODUCT, $this->shop()->sell($user, $bigger, 5000)['result'], 'the 15-seat, 3650-day card is not sold at the price of the 6-seat one');
        $this->assertSame(20000, $this->coins($user->id));
        $this->assertSame(0, DB::table('packs')->where('user_id', $user->id)->count());

        $this->assertSame(SeatCards::SOLD, $this->shop()->sell($user, $offered, 5000)['result']);
        $this->assertSame(15000, $this->coins($user->id));
    }

    public function test_a_product_dearer_than_the_price_passed_in_is_sold_to_a_balance_between_the_two(): void
    {
        $id = $this->card(500);
        $user = $this->makeUser(['coin_balance' => 200]);

        $this->assertSame(SeatCards::SOLD, $this->shop()->sell($user, $id, 100)['result']);
        $this->assertSame(100, $this->coins($user->id));
    }

    public function test_a_price_below_one_offers_no_card(): void
    {
        $this->card(100);
        $user = $this->makeUser();

        $this->assertNull($this->shop()->held($user->id, 0)['product']);
        $this->assertNull($this->shop()->held($user->id, -5)['product']);
        $this->assertNotNull($this->shop()->held($user->id, 1)['product']);
    }

    public function test_the_migration_adds_the_card_once_and_leaves_any_existing_card_alone(): void
    {
        $migration = require self::MIGRATION;

        $migration->up();
        $migration->up();
        $this->assertSame(1, DB::table('wares')->where('type', 100)->where('get_type', 100)->where('num', 6)->count());
        $row = DB::table('wares')->where('type', 100)->first();
        $this->assertSame([1, 30, 0, 0], [(int) $row->enable, (int) $row->expire, (int) $row->price, (int) $row->level]);

        DB::table('wares')->where('type', 100)->delete();
        $own = $this->card(77, ['enable' => 0]);
        $migration->up();
        $this->assertSame(1, DB::table('wares')->where('type', 100)->count(), 'a stopped card of the owner is not duplicated');
        $this->assertSame(77, (int) DB::table('wares')->where('id', $own)->value('price'));
    }

    public function test_the_migration_down_removes_only_its_own_card_and_not_a_held_one(): void
    {
        $migration = require self::MIGRATION;
        $migration->up();
        $id = (int) DB::table('wares')->where('type', 100)->value('id');
        $user = $this->makeUser(['coin_balance' => 1000]);
        $this->assertSame(SeatCards::SOLD, $this->shop()->sell($user, $id, 10)['result']);

        $migration->down();
        $this->assertSame(1, DB::table('wares')->where('id', $id)->count(), 'a card a user holds stays');

        DB::table('packs')->where('target_id', $id)->delete();
        $migration->down();
        $this->assertSame(0, DB::table('wares')->where('id', $id)->count());

        $own = $this->card(100);
        $migration->down();
        $this->assertSame(1, DB::table('wares')->where('id', $own)->count(), 'a product of the owner is never removed');
    }
}
