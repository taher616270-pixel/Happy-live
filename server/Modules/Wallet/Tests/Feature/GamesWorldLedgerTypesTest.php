<?php

namespace Modules\Wallet\Tests\Feature;

use App\Admin\Support\PanelSlots;
use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\Entities\UserCoinLog;
use Modules\Wallet\Http\Resources\UserCoinLogResource;
use Modules\Wallet\Services\Ledger\IdempotencyKeyConflict;
use Modules\Wallet\Support\CoinChargeReasons;
use Modules\Wallet\Support\CoinCreditReasons;
use Modules\Wallet\Tests\Support\FakeCreditManifests;
use Modules\Wallet\Tests\Support\NewGiftFlag;
use Tests\TestCase;

/**
 * The two ledger types of the virtual world (a feature of its own, listed in ITS feature.json, registered in ITS provider; the wallet names neither):
 * `games_world_purchase` is what a purchase takes (wallet.charge_coins, reason `games-world-purchase`), `games_world_payout` is what a payout gives
 * (wallet.credit_coins, reason `games-world-payout`). This pins the exact registration the feature must write, and that a line shows in the coin log
 * under the feature's own title.
 */
class GamesWorldLedgerTypesTest extends TestCase
{
    use DatabaseTransactions;
    use FakeCreditManifests;

    protected function setUp(): void
    {
        parent::setUp();
        app('translator')->setLoaded([]);
        $this->fakeCreditManifests(['games_world' => ['games_world_payout']], ['games_world' => ['games_world_purchase']]);
        PanelSlots::register(CoinChargeReasons::PLACE, 'games-world-purchase', 'games_world', ['type' => 'games_world_purchase', 'title' => 'wallet_reason_games_world_purchase', 'sub_type' => 'games_world', 'item_name' => 'games_world_purchase']);
        PanelSlots::register(CoinCreditReasons::PLACE, 'games-world-payout', 'games_world', ['type' => 'games_world_payout', 'title' => 'wallet_reason_games_world_payout', 'sub_type' => 'games_world', 'item_name' => 'games_world_payout']);
    }

    protected function tearDown(): void
    {
        PanelSlots::forget(CoinChargeReasons::PLACE, 'games-world-purchase');
        PanelSlots::forget(CoinCreditReasons::PLACE, 'games-world-payout');
        PanelSlots::forget(CoinChargeReasons::PLACE, 'gw-spoof');
        PanelSlots::forget(CoinCreditReasons::PLACE, 'gw-spoof');
        PanelSlots::forget(CoinCreditReasons::PLACE, 'gw-both');
        PanelSlots::forget(CoinChargeReasons::PLACE, 'gw-both');
        PanelSlots::forget(CoinCreditReasons::PLACE, 'gw-twin');
        PanelSlots::forget(CoinChargeReasons::PLACE, 'gw-twin');
        $this->forgetFakeCreditManifests();
        parent::tearDown();
    }

    private function user(int $coins = 100): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'gw-' . uniqid(), 'uid' => 'GW' . random_int(100000, 999999), 'coin_balance' => $coins, ...NewGiftFlag::zero(),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return User::findOrFail($id);
    }

    private function balance(User $u): int
    {
        return (int) DB::table('users')->where('id', $u->id)->value('coin_balance');
    }

    public function test_the_two_types_are_accepted_one_as_a_charge_and_one_as_a_credit(): void
    {
        $this->assertContains('games-world-purchase', CoinChargeReasons::accepted());
        $this->assertContains('games-world-payout', CoinCreditReasons::accepted());
        $this->assertNotContains('games-world-payout', CoinChargeReasons::accepted());
        $this->assertNotContains('games-world-purchase', CoinCreditReasons::accepted());
    }

    public function test_a_purchase_takes_the_coins_once_and_shows_in_the_log_under_its_title(): void
    {
        $u = $this->user(100);

        $first = FeatureCalls::call('wallet.charge_coins', null, $u, 40, 'games-world-purchase', 'gw:order:1');
        $again = FeatureCalls::call('wallet.charge_coins', null, $u, 40, 'games-world-purchase', 'gw:order:1');

        $this->assertSame(60, $first['balance']);
        $this->assertTrue($again['replayed']);
        $this->assertSame(60, $this->balance($u));
        $this->assertSame(1, UserCoinLog::query()->where('user_id', $u->id)->count());
        $line = UserCoinLog::query()->where('user_id', $u->id)->first();
        $this->assertSame(['games_world_purchase', 'games_world', 'games_world_purchase', -40], [$line->type, $line->sub_type, $line->item_name, (int) $line->amount]);
        $this->assertSame(__('wallet_reason_games_world_purchase'), (new UserCoinLogResource($line))->toArray(request())['title']);
    }

    public function test_a_purchase_the_balance_cannot_cover_takes_nothing_and_writes_nothing(): void
    {
        $u = $this->user(30);

        $this->assertNull(FeatureCalls::call('wallet.charge_coins', null, $u, 40, 'games-world-purchase', 'gw:order:2'));
        $this->assertSame(30, $this->balance($u));
        $this->assertSame(0, UserCoinLog::query()->where('user_id', $u->id)->count());
    }

    public function test_a_payout_gives_the_coins_and_shows_in_the_log_under_its_title(): void
    {
        $u = $this->user(10);

        FeatureCalls::call('wallet.credit_coins', null, $u, 25, 'games-world-payout', 'gw:win:1');

        $this->assertSame(35, $this->balance($u));
        $line = UserCoinLog::query()->where('user_id', $u->id)->firstOrFail();
        $this->assertSame(['games_world_payout', 'games_world', 'games_world_payout', 25], [$line->type, $line->sub_type, $line->item_name, (int) $line->amount]);
        $this->assertSame(__('wallet_reason_games_world_payout'), (new UserCoinLogResource($line))->toArray(request())['title']);
    }

    public function test_another_feature_cannot_take_coins_under_the_worlds_type(): void
    {
        $this->fakeCreditManifests(['games_world' => ['games_world_payout'], 'some_other_feature' => []], ['games_world' => ['games_world_purchase']]);
        PanelSlots::register(CoinChargeReasons::PLACE, 'gw-spoof', 'some_other_feature', ['type' => 'games_world_purchase']);
        $u = $this->user(100);

        $this->expectException(\InvalidArgumentException::class);
        try {
            FeatureCalls::call('wallet.charge_coins', null, $u, 5, 'gw-spoof', 'k');
        } finally {
            $this->assertSame(100, $this->balance($u));
        }
    }

    public function test_a_payout_repeated_under_the_same_key_credits_once(): void
    {
        $u = $this->user(10);

        FeatureCalls::call('wallet.credit_coins', null, $u, 25, 'games-world-payout', 'gw:win:2');
        FeatureCalls::call('wallet.credit_coins', null, $u, 25, 'games-world-payout', 'gw:win:2');

        $this->assertSame(35, $this->balance($u));
        $this->assertSame(1, UserCoinLog::query()->where('user_id', $u->id)->count());
    }

    public function test_the_same_key_with_another_amount_is_a_conflict_on_both_sides(): void
    {
        $u = $this->user(100);
        FeatureCalls::call('wallet.charge_coins', null, $u, 10, 'games-world-purchase', 'gw:k:1');
        FeatureCalls::call('wallet.credit_coins', null, $u, 10, 'games-world-payout', 'gw:k:2');

        foreach ([
            fn () => FeatureCalls::call('wallet.charge_coins', null, $u, 11, 'games-world-purchase', 'gw:k:1'),
            fn () => FeatureCalls::call('wallet.credit_coins', null, $u, 11, 'games-world-payout', 'gw:k:2'),
        ] as $call) {
            try {
                $call();
                $this->fail('the conflict was not raised');
            } catch (IdempotencyKeyConflict) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame(100, $this->balance($u));
        $this->assertSame(2, UserCoinLog::query()->where('user_id', $u->id)->count());
    }

    public function test_another_feature_cannot_give_coins_under_the_worlds_credit_type(): void
    {
        $this->fakeCreditManifests(['games_world' => ['games_world_payout'], 'some_other_feature' => []], ['games_world' => ['games_world_purchase']]);
        PanelSlots::register(CoinCreditReasons::PLACE, 'gw-spoof', 'some_other_feature', ['type' => 'games_world_payout']);
        $u = $this->user(100);

        $this->assertTrue($this->refused(fn () => FeatureCalls::call('wallet.credit_coins', null, $u, 5, 'gw-spoof', 'k')));
        $this->assertSame(100, $this->balance($u));
    }

    public function test_a_type_listed_as_credit_and_charge_together_is_refused_both_ways(): void
    {
        $this->fakeCreditManifests(['games_world' => ['games_world_payout', 'games_world_purchase']], ['games_world' => ['games_world_purchase']]);
        $u = $this->user(100);

        $this->assertTrue($this->refused(fn () => FeatureCalls::call('wallet.charge_coins', null, $u, 5, 'games-world-purchase', 'k')));
        PanelSlots::register(CoinCreditReasons::PLACE, 'gw-both', 'games_world', ['type' => 'games_world_purchase']);
        $this->assertTrue($this->refused(fn () => FeatureCalls::call('wallet.credit_coins', null, $u, 5, 'gw-both')));
        $this->assertSame(100, $this->balance($u));
    }

    public function test_two_features_listing_the_same_type_are_both_refused(): void
    {
        $this->fakeCreditManifests(['games_world' => ['games_world_payout'], 'twin_feature' => ['games_world_payout']], ['games_world' => ['games_world_purchase'], 'twin_feature' => ['games_world_purchase']]);
        PanelSlots::register(CoinCreditReasons::PLACE, 'gw-twin', 'twin_feature', ['type' => 'games_world_payout']);
        PanelSlots::register(CoinChargeReasons::PLACE, 'gw-twin', 'twin_feature', ['type' => 'games_world_purchase']);
        $u = $this->user(100);

        foreach (['games-world-payout', 'gw-twin'] as $reason) {
            $this->assertTrue($this->refused(fn () => FeatureCalls::call('wallet.credit_coins', null, $u, 5, $reason)), $reason);
        }
        foreach (['games-world-purchase', 'gw-twin'] as $reason) {
            $this->assertTrue($this->refused(fn () => FeatureCalls::call('wallet.charge_coins', null, $u, 5, $reason, 'k')), $reason);
        }
        $this->assertSame(100, $this->balance($u));
    }

    private function refused(callable $call): bool
    {
        try {
            $call();
        } catch (\InvalidArgumentException) {
            return true;
        }

        return false;
    }
}
