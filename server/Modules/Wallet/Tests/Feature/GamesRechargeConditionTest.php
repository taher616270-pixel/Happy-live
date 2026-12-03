<?php

namespace Modules\Wallet\Tests\Feature;

use App\Admin\Support\PanelSlots;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\Support\GamesRechargeCondition;
use Modules\Wallet\Tests\Support\NeedsOtherFeatures;
use Modules\Wallet\Tests\Support\NewGiftFlag;
use Tests\TestCase;

/**
 * The wallet's condition for opening the games: coins charged in total plus the sub charger offset reach the admin's amount (0 = any charge).
 */
class GamesRechargeConditionTest extends TestCase
{
    use DatabaseTransactions;
    use NeedsOtherFeatures;

    private const PLACE = 'games.unlock_conditions';

    private function user(?int $total, ?int $sub): int
    {
        // the two columns are the payment gateways' (users-columns.json): the wallet reads them where they exist
        $this->needs(['users.total_charge_coins', 'users.sub_charger_coins']);

        return DB::table('users')->insertGetId([
            'name' => 'gr-' . uniqid(), 'uid' => 'GR' . random_int(100000, 999999), 'coin_balance' => 0,
            'total_charge_coins' => $total, 'sub_charger_coins' => $sub, ...NewGiftFlag::zero(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_no_charge_at_all_opens_nothing_even_when_the_amount_is_zero(): void
    {
        $this->assertFalse(GamesRechargeCondition::met($this->user(0, 0), 0));
        $this->assertFalse(GamesRechargeCondition::met($this->user(null, null), null));
    }

    public function test_one_coin_charged_opens_it_when_the_amount_is_zero_or_unset(): void
    {
        $this->assertTrue(GamesRechargeCondition::met($this->user(1, 0), 0));
        $this->assertTrue(GamesRechargeCondition::met($this->user(1, null), null));
    }

    public function test_the_sum_of_the_total_and_the_offset_is_compared_with_the_amount(): void
    {
        $id = $this->user(5, 3);

        $this->assertTrue(GamesRechargeCondition::met($id, 8));
        $this->assertFalse(GamesRechargeCondition::met($id, 9));
        $this->assertTrue(GamesRechargeCondition::met($this->user(null, 10), 10), 'the offset alone counts');
        $this->assertTrue(GamesRechargeCondition::met($this->user(10, null), 10), 'a null column is zero');
    }

    public function test_an_unknown_user_meets_nothing(): void
    {
        $this->assertFalse(GamesRechargeCondition::met(987654321, 0));
    }

    public function test_the_wallet_registers_the_recharge_condition_with_the_games_config(): void
    {
        if (! class_exists(GamesRechargeCondition::CONDITIONS_CLASS)) {
            // the games are not in this install: a stand-in with the same place, so the registration can be read
            eval('namespace Modules\\Games\\Support; final class UnlockConditions { public static function register(string $key, string $owner, array $data): void { \\App\\Admin\\Support\\PanelSlots::register("games.unlock_conditions", $key, $owner, $data); } }');
        }
        PanelSlots::forget(self::PLACE, 'recharge');

        GamesRechargeCondition::register();

        $slot = PanelSlots::get(self::PLACE, 'recharge');
        $this->assertSame('games_min_recharge', $slot['threshold']['config']);
        $this->assertSame(0, $slot['threshold']['default']);
        $this->assertSame(0, $slot['threshold']['min']);
        $this->assertTrue(is_callable($slot['check']));
        foreach (['en', 'ar'] as $lang) {
            $texts = json_decode((string) file_get_contents(base_path("Modules/Wallet/Resources/lang/{$lang}.json")), true);
            foreach ([$slot['label'], $slot['hint'], $slot['threshold']['label'], $slot['threshold']['hint']] as $key) {
                $this->assertArrayHasKey($key, $texts, "{$lang}: {$key}");
            }
        }
        PanelSlots::forget(self::PLACE, 'recharge');
    }
}
