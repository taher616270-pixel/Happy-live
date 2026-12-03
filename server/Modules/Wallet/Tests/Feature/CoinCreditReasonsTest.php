<?php

namespace Modules\Wallet\Tests\Feature;

use App\Admin\Support\PanelSlots;
use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\Http\Resources\UserCoinLogResource;
use Modules\Wallet\Enum\UserCoinLogType;
use Modules\Wallet\Services\Ledger\CoinCredit;
use Modules\Wallet\Support\CoinCreditReasons;
use Modules\Wallet\Tests\Support\NewGiftFlag;
use Tests\TestCase;

/**
 * The reasons of `wallet.credit_coins` are registered by the features (PanelSlots 'wallet.credit_reason'), not listed by the wallet:
 * a registered reason pays once per key and writes its line under the type it named; any other reason is refused.
 */
class CoinCreditReasonsTest extends TestCase
{
    use DatabaseTransactions;
    use \Modules\Wallet\Tests\Support\FakeCreditManifests;

    private const REASON = 'qa-wallet-reason';

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeCreditManifests();
        PanelSlots::register(CoinCreditReasons::PLACE, self::REASON, 'cp', ['type' => 'cp', 'title' => 'coin_log_type_charge_event']);
    }

    protected function tearDown(): void
    {
        $this->forgetFakeCreditManifests();
        foreach (['qa-wallet-reason', 'charge-event', 'weekly-star', 'bad-recharge', 'bad-type', 'cp-level-reward', 'cp-refund'] as $reason) {
            PanelSlots::forget(CoinCreditReasons::PLACE, $reason);
        }
        parent::tearDown();
    }

    private function user(int $coins = 100): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'ccr-' . uniqid(), 'uid' => 'CCR' . random_int(100000, 999999), 'coin_balance' => $coins, ...NewGiftFlag::zero(),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return User::findOrFail($id);
    }

    private function balance(User $u): int
    {
        return (int) DB::table('users')->where('id', $u->id)->value('coin_balance');
    }

    public function test_a_registered_reason_with_a_dash_pays_once_for_one_key(): void
    {
        $u = $this->user(100);

        FeatureCalls::call('wallet.credit_coins', null, $u, 40, self::REASON, 'event:1:u' . $u->id);
        $second = FeatureCalls::call('wallet.credit_coins', null, $u, 40, self::REASON, 'event:1:u' . $u->id);

        $this->assertSame(140, $this->balance($u));
        $this->assertEquals(140, $second);
        $lines = DB::table('user_coin_logs')->where('user_id', $u->id)->get();
        $this->assertCount(1, $lines);
        $this->assertSame('cp', $lines[0]->type, 'written under the type the reason named');
    }

    /** @return array{type:string,sub_type:string,item_name:string,amount:int,class:string} */
    private function lineOf(User $u): array
    {
        $log = DB::table('user_coin_logs')->where('user_id', $u->id)->first();
        $ledger = DB::table('f_wallet__coin_ledger')->where('user_id', $u->id)->first();

        return ['type' => $log->type, 'sub_type' => $log->sub_type, 'item_name' => $log->item_name, 'amount' => (int) $log->amount, 'class' => $ledger->class];
    }

    public function test_the_item_name_of_the_slot_makes_the_cp_level_reward_the_line_cp_service_writes_and_a_free_mint(): void
    {
        PanelSlots::register(CoinCreditReasons::PLACE, 'cp-level-reward', 'cp', ['type' => 'cp', 'item_name' => 'cps']);
        $viaCall = $this->user(100);
        $direct = $this->user(100);

        FeatureCalls::call('wallet.credit_coins', null, $viaCall, 25, 'cp-level-reward', 'cp:level:1:u' . $viaCall->id);
        CoinCredit::credit($direct, 25, UserCoinLogType::CP, 'cps');

        $line = $this->lineOf($viaCall);
        $this->assertSame(['type' => 'cp', 'sub_type' => 'cps', 'item_name' => 'cps', 'amount' => 25, 'class' => 'mint_free'], $line);
        $this->assertSame($this->lineOf($direct), $line, 'the same line as the one the CP service writes itself');
    }

    public function test_a_reason_without_an_item_name_is_written_as_before(): void
    {
        PanelSlots::register(CoinCreditReasons::PLACE, 'cp-refund', 'cp', ['type' => 'cp']);
        $u = $this->user(100);

        FeatureCalls::call('wallet.credit_coins', null, $u, 25, 'cp-refund');

        $this->assertSame(['type' => 'cp', 'sub_type' => 'cps', 'item_name' => 'cp', 'amount' => 25, 'class' => 'burn_adjust'], $this->lineOf($u));
    }

    public function test_the_item_name_of_a_slot_is_read_only_from_a_string(): void
    {
        PanelSlots::register(CoinCreditReasons::PLACE, 'cp-level-reward', 'cp', ['type' => 'cp', 'item_name' => ['cps']]);
        $this->assertNull(CoinCreditReasons::itemNameOf('cp-level-reward'));
        $this->assertNull(CoinCreditReasons::itemNameOf(null));
        $this->assertNull(CoinCreditReasons::itemNameOf('nonsense'));
    }

    public function test_an_empty_item_name_is_none_and_the_line_keeps_the_type_default(): void
    {
        PanelSlots::register(CoinCreditReasons::PLACE, 'cp-refund', 'cp', ['type' => 'cp', 'item_name' => '']);
        $u = $this->user(100);

        FeatureCalls::call('wallet.credit_coins', null, $u, 25, 'cp-refund');

        $this->assertNull(CoinCreditReasons::itemNameOf('cp-refund'));
        $this->assertSame('cp', $this->lineOf($u)['item_name'], 'the default of the type, not an empty name');
    }

    public function test_a_long_item_name_is_cut_to_a_hundred_and_a_three_byte_one_is_cut_between_letters(): void
    {
        $euro40 = str_repeat("\u{20AC}", 40);
        $euro33 = str_repeat("\u{20AC}", 33);
        PanelSlots::register(CoinCreditReasons::PLACE, 'cp-level-reward', 'cp', ['type' => 'cp', 'item_name' => str_repeat('a', 300)]);
        $ascii = $this->user(100);
        FeatureCalls::call('wallet.credit_coins', null, $ascii, 25, 'cp-level-reward');
        $this->assertSame(str_repeat('a', 100), $this->lineOf($ascii)['item_name']);

        PanelSlots::register(CoinCreditReasons::PLACE, 'cp-level-reward', 'cp', ['type' => 'cp', 'item_name' => $euro40]);
        $euro = $this->user(100);
        FeatureCalls::call('wallet.credit_coins', null, $euro, 25, 'cp-level-reward');

        $this->assertSame($euro33, $this->lineOf($euro)['item_name'], '99 bytes: no letter is cut in half, the credit is not refused by the database');
        $this->assertSame(125, $this->balance($euro));
    }

    public function test_the_item_and_sub_type_of_a_features_own_type_are_cut_between_letters_too(): void
    {
        $euro40 = str_repeat("\u{20AC}", 40);
        $meta = \Modules\Wallet\Support\RegisteredCoinLogType::fromSlot('qa_own', ['item_name' => $euro40, 'sub_type' => $euro40])->meta();

        $this->assertSame(str_repeat("\u{20AC}", 33), $meta['item_name']);
        $this->assertSame(str_repeat("\u{20AC}", 33), $meta['sub_type']);
    }

    public function test_the_log_shows_the_translated_title_the_feature_gave(): void
    {
        PanelSlots::forget(CoinCreditReasons::PLACE, self::REASON);
        PanelSlots::register(CoinCreditReasons::PLACE, self::REASON, 'cp', ['type' => 'cp', 'title' => 'wallet::wallet.general_title']);
        $u = $this->user();
        FeatureCalls::call('wallet.credit_coins', null, $u, 5, self::REASON, 'event:2:u' . $u->id);

        $row = \Modules\Wallet\Entities\UserCoinLog::query()->where('user_id', $u->id)->firstOrFail();
        $shown = (new UserCoinLogResource($row))->toArray(request());

        $this->assertSame(__('wallet::wallet.general_title'), $shown['title']);
    }

    public function test_an_old_line_of_a_type_without_a_registered_title_reads_as_before(): void
    {
        $u = $this->user();
        DB::table('user_coin_logs')->insert([
            'user_id' => $u->id, 'type' => 'weekly_star', 'sub_type' => 'weekly_stars', 'amount' => 3, 'amount_before' => 0, 'item_name' => 'rewards',
            'helper_amount' => 0, 'from_date' => now(), 'to_date' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $row = \Modules\Wallet\Entities\UserCoinLog::query()->where('user_id', $u->id)->firstOrFail();

        $this->assertSame(__('coin_log_type_weekly_star'), (new UserCoinLogResource($row))->toArray(request())['title']);
    }

    public function test_an_unregistered_reason_is_refused_and_pays_nothing(): void
    {
        $u = $this->user(100);

        try {
            FeatureCalls::call('wallet.credit_coins', null, $u, 10, 'weekly-star');
            $this->fail('an unregistered reason was accepted');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('not registered', $e->getMessage());
        }

        $this->assertSame(100, $this->balance($u));
        $this->assertSame(0, DB::table('user_coin_logs')->where('user_id', $u->id)->count());
    }

    public function test_a_reason_registered_later_is_accepted_and_a_forgotten_one_is_refused_again(): void
    {
        $u = $this->user(100);
        PanelSlots::register(CoinCreditReasons::PLACE, 'weekly-star', 'events', ['type' => 'weekly_cp']);
        FeatureCalls::call('wallet.credit_coins', null, $u, 10, 'weekly-star');
        $this->assertSame(110, $this->balance($u));

        PanelSlots::forget(CoinCreditReasons::PLACE, 'weekly-star');
        $this->expectException(\InvalidArgumentException::class);
        FeatureCalls::call('wallet.credit_coins', null, $u, 10, 'weekly-star');
    }

    public function test_a_reason_cannot_name_a_recharge_or_an_unknown_type(): void
    {
        $u = $this->user(100);
        PanelSlots::register(CoinCreditReasons::PLACE, 'bad-recharge', 'wallet', ['type' => 'admin_charge']);
        PanelSlots::register(CoinCreditReasons::PLACE, 'bad-type', 'wallet', ['type' => 'no_such_type']);

        foreach (['bad-recharge', 'bad-type'] as $reason) {
            try {
                FeatureCalls::call('wallet.credit_coins', null, $u, 10, $reason);
                $this->fail("{$reason} was accepted");
            } catch (\InvalidArgumentException) {
            }
        }
        $this->assertSame(100, $this->balance($u));
    }
}
