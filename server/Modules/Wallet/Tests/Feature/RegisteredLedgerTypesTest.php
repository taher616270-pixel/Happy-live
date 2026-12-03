<?php

namespace Modules\Wallet\Tests\Feature;

use App\Admin\Support\PanelSlots;
use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\Entities\UserCoinLog;
use Modules\Wallet\Enum\UserCoinLogType;
use Modules\Wallet\Http\Resources\UserCoinLogResource;
use Modules\Wallet\Support\CoinChargeReasons;
use Modules\Wallet\Support\CoinCreditReasons;
use Modules\Wallet\Tests\Support\FakeCreditManifests;
use Modules\Wallet\Tests\Support\NewGiftFlag;
use Tests\TestCase;

/**
 * A feature brings its own ledger types with its reasons: a made-up feature (`qa_feature`) lists `qa_boom` as a credit type and `qa_create` as a charge
 * type in its manifest and registers a reason for each; the lines are written under those types, shown under the feature's titles, and a reason
 * that is not listed, or a type of the wallet's own, is refused. No case of UserCoinLogType names it.
 */
class RegisteredLedgerTypesTest extends TestCase
{
    use DatabaseTransactions;
    use FakeCreditManifests;

    protected function setUp(): void
    {
        parent::setUp();
        app('translator')->setLoaded([]);
        $this->fakeCreditManifests(['qa_feature' => ['qa_boom']], ['qa_feature' => ['qa_create']]);
        PanelSlots::register(CoinCreditReasons::PLACE, 'qa-boom', 'qa_feature', ['type' => 'qa_boom', 'sub_type' => 'qa_feature', 'item_name' => 'qa_boom_item', 'title' => 'wallet::wallet.general_title']);
        PanelSlots::register(CoinChargeReasons::PLACE, 'qa-create', 'qa_feature', ['type' => 'qa_create', 'sub_type' => 'qa_feature', 'item_name' => 'qa_create_item', 'title' => 'Wallet Transactions']);
    }

    protected function tearDown(): void
    {
        foreach (['qa-boom', 'qa-b2', 'qa-x', 'qa-enum', 'qa-both'] as $r) {
            PanelSlots::forget(CoinCreditReasons::PLACE, $r);
        }
        foreach (['qa-create', 'qa-c2', 'qa-x', 'qa-enum', 'qa-both'] as $r) {
            PanelSlots::forget(CoinChargeReasons::PLACE, $r);
        }
        $this->forgetFakeCreditManifests();
        parent::tearDown();
    }

    private function user(int $coins = 100): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'rlt-' . uniqid(), 'uid' => 'RLT' . random_int(100000, 999999), 'coin_balance' => $coins, ...NewGiftFlag::zero(),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return User::findOrFail($id);
    }

    private function balance(User $u): int
    {
        return (int) DB::table('users')->where('id', $u->id)->value('coin_balance');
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

    public function test_a_registered_credit_type_is_written_to_the_ledger_and_shown_under_its_title(): void
    {
        $u = $this->user();

        FeatureCalls::call('wallet.credit_coins', null, $u, 30, 'qa-boom', 'b:1');

        $line = UserCoinLog::query()->where('user_id', $u->id)->firstOrFail();
        $this->assertSame(['qa_boom', 'qa_feature', 'qa_boom_item', 30], [$line->type, $line->sub_type, $line->item_name, (int) $line->amount]);
        $this->assertSame(130, $this->balance($u));
        $shown = (new UserCoinLogResource($line))->toArray(request());
        $this->assertSame(__('wallet::wallet.general_title'), $shown['title']);
        $this->assertSame('qa_boom_item', $shown['item_name'], 'the line is shown, not turned into the generic name');
    }

    public function test_a_registered_charge_type_takes_the_coins_writes_the_line_and_is_shown_under_its_title(): void
    {
        $u = $this->user();

        $r = FeatureCalls::call('wallet.charge_coins', null, $u, 40, 'qa-create', 'c:1');

        $this->assertSame(60, $r['balance']);
        $line = UserCoinLog::query()->where('user_id', $u->id)->firstOrFail();
        $this->assertSame(['qa_create', 'qa_feature', 'qa_create_item', -40], [$line->type, $line->sub_type, $line->item_name, (int) $line->amount]);
        $this->assertSame(__('Wallet Transactions'), (new UserCoinLogResource($line))->toArray(request())['title']);
    }

    public function test_the_charge_is_idempotent_and_a_short_balance_takes_nothing(): void
    {
        $u = $this->user(100);

        FeatureCalls::call('wallet.charge_coins', null, $u, 40, 'qa-create', 'c:2');
        $again = FeatureCalls::call('wallet.charge_coins', null, $u, 40, 'qa-create', 'c:2');
        $short = FeatureCalls::call('wallet.charge_coins', null, $u, 500, 'qa-create', 'c:3');

        $this->assertTrue($again['replayed']);
        $this->assertNull($short);
        $this->assertSame(60, $this->balance($u));
        $this->assertSame(1, UserCoinLog::query()->where('user_id', $u->id)->count());
    }

    public function test_one_key_under_two_reasons_is_two_operations(): void
    {
        PanelSlots::register(CoinChargeReasons::PLACE, 'qa-c2', 'qa_feature', ['type' => 'qa_create']);
        $u = $this->user(100);

        FeatureCalls::call('wallet.charge_coins', null, $u, 10, 'qa-create', 'same');
        FeatureCalls::call('wallet.charge_coins', null, $u, 10, 'qa-c2', 'same');

        $this->assertSame(80, $this->balance($u));
    }

    public function test_a_reason_that_is_not_listed_by_its_feature_is_refused(): void
    {
        PanelSlots::register(CoinCreditReasons::PLACE, 'qa-x', 'some_other_feature', ['type' => 'qa_boom']);
        PanelSlots::register(CoinChargeReasons::PLACE, 'qa-x', 'some_other_feature', ['type' => 'qa_create']);
        $u = $this->user();

        $this->assertTrue($this->refused(fn () => FeatureCalls::call('wallet.credit_coins', null, $u, 5, 'qa-x')));
        $this->assertTrue($this->refused(fn () => FeatureCalls::call('wallet.charge_coins', null, $u, 5, 'qa-x', 'k')));
        $this->assertSame(100, $this->balance($u));
    }

    public function test_an_unregistered_reason_is_refused_on_both_sides(): void
    {
        $u = $this->user();

        $this->assertTrue($this->refused(fn () => FeatureCalls::call('wallet.credit_coins', null, $u, 5, 'nobody-registered-this')));
        $this->assertTrue($this->refused(fn () => FeatureCalls::call('wallet.charge_coins', null, $u, 5, 'nobody-registered-this', 'k')));
        $this->assertSame(100, $this->balance($u));
    }

    public function test_a_charge_reason_cannot_name_a_type_of_the_wallet_and_the_three_old_reasons_still_work(): void
    {
        $this->fakeCreditManifests(['qa_feature' => ['qa_boom']], ['qa_feature' => ['qa_create', 'vip', 'gifts']]);
        PanelSlots::register(CoinChargeReasons::PLACE, 'qa-enum', 'qa_feature', ['type' => 'gifts']);
        $u = $this->user();

        $this->assertTrue($this->refused(fn () => FeatureCalls::call('wallet.charge_coins', null, $u, 5, 'qa-enum', 'k')));
        $this->assertSame(95, FeatureCalls::call('wallet.charge_coins', null, $u, 5, 'vip', 'k:vip')['balance']);
    }

    public function test_a_type_is_a_credit_type_or_a_charge_type_never_both(): void
    {
        $this->fakeCreditManifests(['qa_feature' => ['qa_boom', 'qa_create']], ['qa_feature' => ['qa_create']]);
        PanelSlots::register(CoinCreditReasons::PLACE, 'qa-both', 'qa_feature', ['type' => 'qa_create']);
        $u = $this->user();

        $this->assertTrue($this->refused(fn () => FeatureCalls::call('wallet.credit_coins', null, $u, 5, 'qa-both')));
        $this->assertTrue($this->refused(fn () => FeatureCalls::call('wallet.charge_coins', null, $u, 5, 'qa-create', 'k')));
    }

    public function test_a_reason_of_a_wallet_type_still_needs_the_wallets_rules(): void
    {
        PanelSlots::register(CoinCreditReasons::PLACE, 'qa-enum', 'qa_feature', ['type' => UserCoinLogType::ADMIN_ADJUSTMENT->value]);
        $this->fakeCreditManifests(['qa_feature' => ['qa_boom', 'admin_adjustment']]);
        $u = $this->user();

        $this->assertTrue($this->refused(fn () => FeatureCalls::call('wallet.credit_coins', null, $u, 5, 'qa-enum')));
    }

    /** @dataProvider badValues */
    public function test_a_type_value_that_is_not_a_plain_lowercase_word_is_refused(string $value): void
    {
        $this->fakeCreditManifests(['qa_feature' => [$value]]);
        PanelSlots::register(CoinCreditReasons::PLACE, 'qa-x', 'qa_feature', ['type' => $value]);
        $u = $this->user();

        $this->assertTrue($this->refused(fn () => FeatureCalls::call('wallet.credit_coins', null, $u, 5, 'qa-x')), $value);
    }

    public static function badValues(): array
    {
        return ['upper case' => ['QaBoom'], 'a space' => ['qa boom'], 'a digit first' => ['1boom'], 'too long' => [str_repeat('a', 65)], 'a quote' => ["qa'boom"]];
    }

    /** @dataProvider badSlots */
    public function test_the_manifest_slots_are_checked_by_the_real_validator(string $slot, mixed $value, bool $bad): void
    {
        $manifest = json_decode((string) file_get_contents(base_path('Modules/Wallet/feature.json')), true);
        $manifest['slots'][$slot] = $value;
        $found = [];
        foreach ((new \App\Features\FeatureValidator())->validate($manifest) as $v) {
            if (str_starts_with($v['path'], "slots.{$slot}")) {
                $found[] = $v['code'];
            }
        }

        $this->assertSame($bad, $found !== [], json_encode($value));
    }

    public static function badSlots(): array
    {
        return [
            'a charge type' => ['wallet_charge_types', [['type' => 'my_feature_price']], false],
            'no charge types' => ['wallet_charge_types', [], false],
            'a charge type of the wallet' => ['wallet_charge_types', [['type' => 'gifts']], true],
            'a plain string' => ['wallet_charge_types', ['my_feature_price'], true],
            'an extra key' => ['wallet_charge_types', [['type' => 'my_feature_price', 'x' => 1]], true],
            'a number' => ['wallet_charge_types', [['type' => 5]], true],
            'upper case' => ['wallet_charge_types', [['type' => 'MyFeaturePrice']], true],
            'a credit type of the feature' => ['wallet_credit_types', [['type' => 'my_feature_prize']], false],
            'a credit type with a quote' => ['wallet_credit_types', [['type' => "my'prize"]], true],
            'a spend type of the wallet' => ['wallet_credit_types', [['type' => 'vip']], true],
        ];
    }

    public function test_no_case_of_the_enum_names_a_feature(): void
    {
        foreach (['my_feature_prize', 'my_feature_other', 'my_feature_price', 'qa_boom', 'qa_create'] as $value) {
            $this->assertNull(UserCoinLogType::tryFrom($value), $value);
        }
    }
}
