<?php

namespace Modules\Wallet\Tests\Feature;

use App\Admin\Support\PanelSlots;
use App\Models\User;
use App\Support\FeatureCalls;
use App\Support\FeatureSwitch;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\Enum\UserCoinLogType;
use Modules\Wallet\Providers\WalletServiceProvider;
use Modules\Wallet\Support\CoinCreditReasons;
use Modules\Wallet\Tests\Support\FakeCreditManifests;
use Modules\Wallet\Tests\Support\NewGiftFlag;
use Tests\TestCase;

/**
 * Who may credit coins under which ledger type (`wallet.credit_coins`): a type belongs to the one feature whose feature.json lists it, a spend or
 * an operator type belongs to nobody, a reason of a feature that is off is refused, and two reasons of one type never share a payout key.
 */
class CoinCreditReasonsOwnershipTest extends TestCase
{
    use DatabaseTransactions;
    use FakeCreditManifests;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeCreditManifests();
    }

    protected function tearDown(): void
    {
        foreach (['x-r', 'a-r', 'b-r', 'a', 'a|b'] as $reason) {
            PanelSlots::forget(CoinCreditReasons::PLACE, $reason);
        }
        $this->switchFeature('levels', true);
        $this->switchFeature('ranking_rewards', true);
        $this->forgetFakeCreditManifests();
        parent::tearDown();
    }

    private function switchFeature(string $slug, bool $on): void
    {
        DB::table('app_features')->updateOrInsert(['slug' => $slug], ['name' => $slug, 'status' => $on ? 1 : 0]);
        Cache::forget("app_feature_status_{$slug}");
        FeatureSwitch::flush();
    }

    private function user(): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'own-' . uniqid(), 'uid' => 'OWN' . random_int(100000, 999999), 'coin_balance' => 100, ...NewGiftFlag::zero(),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return User::findOrFail($id);
    }

    private function balance(User $u): int
    {
        return (int) DB::table('users')->where('id', $u->id)->value('coin_balance');
    }

    private function refused(User $u, string $reason): bool
    {
        try {
            FeatureCalls::call('wallet.credit_coins', null, $u, 7, $reason);
        } catch (\InvalidArgumentException) {
            return true;
        }

        return false;
    }

    /** @dataProvider notCreditable */
    public function test_a_feature_cannot_credit_under_a_spend_or_an_operator_type_even_when_it_lists_it(string $type): void
    {
        $this->fakeCreditManifests(['some_other_feature' => [$type]]);
        PanelSlots::register(CoinCreditReasons::PLACE, 'x-r', 'some_other_feature', ['type' => $type]);
        $u = $this->user();

        $this->assertTrue($this->refused($u, 'x-r'), "a credit under {$type} was accepted");
        $this->assertSame(100, $this->balance($u));
        $this->assertSame(0, DB::table('user_coin_logs')->where('user_id', $u->id)->count());
    }

    public static function notCreditable(): array
    {
        $all = ['vip', 'packs', 'private_comment', 'admin_reward', 'return_charge', 'special_id_purchase', 'admin_adjustment', 'transfer_out', 'admin_charge', 'gifts', 'coin_game', 'family', 'background_images', 'comment'];

        return array_map(fn (string $t) => [$t], array_combine($all, $all));
    }

    /** @dataProvider typesOfOthers */
    public function test_a_feature_that_does_not_list_a_type_cannot_take_it_whoever_boots_first(string $type): void
    {
        PanelSlots::register(CoinCreditReasons::PLACE, 'x-r', 'some_other_feature', ['type' => $type]);
        $u = $this->user();

        $this->assertTrue($this->refused($u, 'x-r'), "{$type} was taken by a feature that does not list it");
        $this->assertSame(100, $this->balance($u));
    }

    public static function typesOfOthers(): array
    {
        $all = ['daily_gift', 'milestone', 'lucky_box', 'exchange', 'cp', 'cps', 'weekly_cp', 'weekly_star', 'charge_event'];

        return array_map(fn (string $t) => [$t], array_combine($all, $all));
    }

    public function test_the_owner_still_pays_after_another_feature_tried_to_take_its_type(): void
    {
        PanelSlots::register(CoinCreditReasons::PLACE, 'x-r', 'some_other_feature', ['type' => 'daily_gift']);
        PanelSlots::register(CoinCreditReasons::PLACE, 'a-r', 'daily_prize', ['type' => 'daily_gift']);
        $u = $this->user();

        $this->assertTrue($this->refused($u, 'x-r'));
        FeatureCalls::call('wallet.credit_coins', null, $u, 5, 'a-r');
        $this->assertSame(105, $this->balance($u));
    }

    public function test_a_type_two_features_list_is_nobodys(): void
    {
        $this->fakeCreditManifests(['some_other_feature' => ['weekly_cp']]);
        PanelSlots::register(CoinCreditReasons::PLACE, 'x-r', 'events', ['type' => 'weekly_cp']);
        PanelSlots::register(CoinCreditReasons::PLACE, 'a-r', 'some_other_feature', ['type' => 'weekly_cp']);
        $u = $this->user();

        $this->assertTrue($this->refused($u, 'x-r'));
        $this->assertTrue($this->refused($u, 'a-r'));
    }

    public function test_the_events_pay_under_weekly_cp_and_the_cp_types_stay_the_cps(): void
    {
        PanelSlots::register(CoinCreditReasons::PLACE, 'x-r', 'events', ['type' => 'weekly_cp']);
        PanelSlots::register(CoinCreditReasons::PLACE, 'a-r', 'events', ['type' => 'cp']);
        PanelSlots::register(CoinCreditReasons::PLACE, 'b-r', 'events', ['type' => 'cps']);
        $u = $this->user();

        FeatureCalls::call('wallet.credit_coins', null, $u, 9, 'x-r', 'w:1');
        $line = DB::table('user_coin_logs')->where('user_id', $u->id)->first();
        $this->assertSame(['weekly_cp', 'weekly_cps', 'rewards'], [$line->type, $line->sub_type, $line->item_name]);
        $this->assertSame(__('coin_log_type_weekly_cp'), UserCoinLogType::WEEKLY_CP->title());
        $this->assertTrue($this->refused($u, 'a-r'), 'the events cannot write under cp');
        $this->assertTrue($this->refused($u, 'b-r'), 'the events cannot write under cps');
    }

    public function test_no_spend_recharge_or_operator_type_is_creditable(): void
    {
        foreach (['gifts', 'coin_game', 'lucky_gift', 'cashback', 'admin_adjustment', 'transfer_out', 'admin_charge', 'bd_charge', 'app_charge', 'google_pay', 'payment', 'family', 'background_images', 'comment'] as $value) {
            $this->assertFalse(CoinCreditReasons::creditable(UserCoinLogType::from($value)), $value);
        }
        $this->assertTrue(CoinCreditReasons::creditable(UserCoinLogType::CHARGE_EVENT));
    }

    public function test_the_real_manifests_list_well_formed_types_and_no_type_twice(): void
    {
        $seen = [];
        foreach (glob(base_path('Modules/*/feature.json')) as $file) {
            $m = json_decode((string) file_get_contents($file), true);
            foreach ([CoinCreditReasons::SLOT => 'credit', \Modules\Wallet\Support\CoinChargeReasons::SLOT => 'charge'] as $slot => $kind) {
                foreach (CoinCreditReasons::typesOf($m, $slot) as $type) {
                    $this->assertTrue(\Modules\Wallet\Support\RegisteredCoinLogType::validValue($type), "{$m['slug']} lists '{$type}' in the wrong form");
                    $case = UserCoinLogType::tryFrom($type);
                    if ($case !== null) {
                        $this->assertSame('credit', $kind, "{$m['slug']} lists the wallet's type '{$type}' as a charge type");
                        $this->assertTrue(CoinCreditReasons::creditable($case), "{$m['slug']} lists '{$type}', which cannot be credited");
                    }
                    $this->assertArrayNotHasKey($type, $seen, "'{$type}' is listed by {$m['slug']} and by " . ($seen[$type]['slug'] ?? ''));
                    $seen[$type] = ['slug' => $m['slug'], 'kind' => $kind];
                }
            }
        }
        $this->addToAssertionCount(1);
    }

    public function test_a_listing_check_that_sees_a_duplicate_or_a_bad_form(): void
    {
        $this->assertFalse(\Modules\Wallet\Support\RegisteredCoinLogType::validValue('My Prize'));
        $this->assertTrue(\Modules\Wallet\Support\RegisteredCoinLogType::validValue('my_feature_prize'));
        $this->assertSame(['my_feature_prize'], CoinCreditReasons::typesOf(['slots' => ['wallet_credit_types' => [['type' => 'my_feature_prize'], 'my_feature_prize']]]));
    }

    /** @return list<string> "code path" of every violation of the slot, from the real validator on the wallet's own manifest carrying the slot */
    private function slotViolations(mixed $value): array
    {
        $manifest = json_decode((string) file_get_contents(base_path('Modules/Wallet/feature.json')), true);
        $manifest['slots']['wallet_credit_types'] = $value;
        $out = [];
        foreach ((new \App\Features\FeatureValidator())->validate($manifest) as $v) {
            if (str_starts_with($v['path'], 'slots.wallet_credit_types')) {
                $out[] = $v['code'] . ' ' . $v['path'];
            }
        }

        return $out;
    }

    /** @dataProvider badShapes */
    public function test_a_bad_wallet_credit_types_value_is_refused_by_the_real_validator(mixed $value): void
    {
        $this->assertNotSame([], $this->slotViolations($value), json_encode($value));
    }

    public static function badShapes(): array
    {
        return [
            'a string' => ['weekly_cp'],
            'an object instead of a list' => [['type' => 'weekly_cp']],
            'a plain string item' => [['weekly_cp']],
            'a number item' => [[5]],
            'a null item' => [[null]],
            'a nested list' => [[['weekly_cp']]],
            'a type that is a number' => [[['type' => 5]]],
            'a type that is null' => [[['type' => null]]],
            'upper case without a space' => [[['type' => 'WeeklyCp']]],
            'with a space' => [[['type' => 'Weekly CP']]],
            'a spend type' => [[['type' => 'vip']]],
            'an operator type' => [[['type' => 'admin_adjustment']]],
            'an extra key' => [[['type' => 'weekly_cp', 'id' => 'x']]],
            'a bad item among good ones' => [[['type' => 'weekly_cp'], ['type' => 7]]],
        ];
    }

    public function test_the_real_validator_accepts_the_objects_shape(): void
    {
        $this->assertSame([], $this->slotViolations([['type' => 'weekly_cp']]));
        $this->assertSame([], $this->slotViolations([['type' => 'cp'], ['type' => 'cps']]));
        $this->assertSame([], $this->slotViolations([['type' => 'a_type_of_the_features_own']]));
        $this->assertSame([], $this->slotViolations([]));
    }

    public function test_the_base_names_no_wallet_key(): void
    {
        $this->assertStringNotContainsString('wallet_credit_types', (string) file_get_contents(base_path('app/Features/FeatureValidator.php')));
        $this->assertNotContains('wallet_credit_types', \App\Features\FeatureValidator::TOP_LEVEL);
    }

    public function test_a_module_nobody_signed_owns_no_type_and_makes_none_ambiguous(): void
    {
        $this->fakeCreditManifests();
        FeatureSwitch::useManifests(fn (): array => [
            'events' => ['slots' => ['wallet_credit_types' => [['type' => 'weekly_cp']]]],
            'unsigned_module' => ['slots' => ['wallet_credit_types' => [['type' => 'weekly_cp'], ['type' => 'daily_gift']]]],
        ]);
        PanelSlots::register(CoinCreditReasons::PLACE, 'x-r', 'events', ['type' => 'weekly_cp']);
        PanelSlots::register(CoinCreditReasons::PLACE, 'a-r', 'unsigned_module', ['type' => 'daily_gift']);
        $u = $this->user();

        $this->assertFalse($this->refused($u, 'x-r'), 'the signed owner is not made ambiguous by an unsigned module');
        $this->assertTrue($this->refused($u, 'a-r'), 'an unsigned module owns nothing');
    }

    public function test_a_title_cannot_rename_a_type_that_is_not_creditable(): void
    {
        $this->fakeCreditManifests(['some_other_feature' => ['admin_charge']]);
        PanelSlots::register(CoinCreditReasons::PLACE, 'x-r', 'some_other_feature', ['type' => 'admin_charge', 'title' => 'wallet::wallet.general_title']);

        $this->assertNull(CoinCreditReasons::titleOf('admin_charge'));
    }

    public function test_the_levels_and_ranking_reasons_are_accepted_while_their_features_are_on(): void
    {
        $u = $this->user();
        FeatureCalls::call('wallet.credit_coins', null, $u, 5, 'level_interval', 'o:1');
        FeatureCalls::call('wallet.credit_coins', null, $u, 5, 'gift-ranking', 'o:2');

        $this->assertSame(110, $this->balance($u));
        $this->assertSame(['level_interval', 'gift-ranking'], DB::table('user_coin_logs')->where('user_id', $u->id)->orderBy('id')->pluck('type')->all());
    }

    public function test_the_levels_and_ranking_reasons_are_refused_while_their_features_are_off(): void
    {
        $this->switchFeature('levels', false);
        $this->switchFeature('ranking_rewards', false);
        $u = $this->user();

        $this->assertTrue($this->refused($u, 'level_interval'));
        $this->assertTrue($this->refused($u, 'gift-ranking'));
        $this->assertNotContains('level_interval', CoinCreditReasons::accepted());
        $this->assertSame(100, $this->balance($u));
    }

    public function test_once_a_feature_lists_its_type_the_temporary_owner_is_out(): void
    {
        $this->fakeCreditManifests(['some_other_feature' => ['level_interval']]);
        PanelSlots::register(CoinCreditReasons::PLACE, 'x-r', 'some_other_feature', ['type' => 'level_interval']);
        $u = $this->user();

        $this->assertFalse($this->refused($u, 'x-r'));
        $this->assertTrue($this->refused($u, 'level_interval'), 'the temporary owner no longer owns a type another feature lists');
    }

    public function test_one_key_under_two_reasons_of_one_type_pays_twice_and_under_one_reason_once(): void
    {
        PanelSlots::register(CoinCreditReasons::PLACE, 'a-r', 'cp', ['type' => 'cp']);
        PanelSlots::register(CoinCreditReasons::PLACE, 'b-r', 'cp', ['type' => 'cp']);
        $u = $this->user();

        FeatureCalls::call('wallet.credit_coins', null, $u, 40, 'a-r', 'k:1');
        FeatureCalls::call('wallet.credit_coins', null, $u, 40, 'b-r', 'k:1');
        $this->assertSame(180, $this->balance($u));

        FeatureCalls::call('wallet.credit_coins', null, $u, 40, 'a-r', 'k:1');
        $this->assertSame(180, $this->balance($u), 'the same reason and key again is a replay');
        $this->assertSame(2, DB::table('user_coin_logs')->where('user_id', $u->id)->count());
    }

    public function test_a_pipe_in_the_reason_or_the_key_cannot_make_two_operations_one(): void
    {
        PanelSlots::register(CoinCreditReasons::PLACE, 'a|b', 'cp', ['type' => 'cp']);
        PanelSlots::register(CoinCreditReasons::PLACE, 'a', 'cp', ['type' => 'cp']);
        $u = $this->user();

        FeatureCalls::call('wallet.credit_coins', null, $u, 10, 'a|b', 'c');
        FeatureCalls::call('wallet.credit_coins', null, $u, 10, 'a', 'b|c');

        $this->assertSame(120, $this->balance($u));
    }

    public function test_a_long_key_still_pays_once_per_reason(): void
    {
        PanelSlots::register(CoinCreditReasons::PLACE, 'a-r', 'cp', ['type' => 'cp']);
        $u = $this->user();
        $key = str_repeat('k', 191);

        FeatureCalls::call('wallet.credit_coins', null, $u, 10, 'a-r', $key);
        FeatureCalls::call('wallet.credit_coins', null, $u, 10, 'a-r', $key);

        $this->assertSame(110, $this->balance($u));
    }

    public function test_the_coin_lines_relation_is_added_only_for_classes_that_exist(): void
    {
        $this->assertSame([User::class], WalletServiceProvider::coinOwnerClasses([User::class, 'Modules\\PaymentGateways\\Entities\\NoSuchAgencyHere']));
        $this->assertSame([], WalletServiceProvider::coinOwnerClasses(['Modules\\Nope\\Missing']));
    }
}
