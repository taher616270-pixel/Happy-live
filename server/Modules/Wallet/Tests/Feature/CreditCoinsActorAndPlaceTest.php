<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature;

use App\Admin\Support\PanelSlots;
use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\Enum\UserCoinLogType;
use Modules\Wallet\Services\Ledger\CoinCredit;
use Modules\Wallet\Services\Ledger\CoinLedger;
use Modules\Wallet\Support\CoinCreditReasons;
use Modules\Wallet\Tests\Support\FakeCreditManifests;
use Modules\Wallet\Tests\Support\NewGiftFlag;
use Tests\TestCase;

/**
 * The coins an admin issues from a reward are recorded with the admin and with the PLACE they came from: `wallet.credit_coins` and `CoinCredit::credit` take the
 * admin that issued them (`actor_admin_id` of both legs), and every line of a type a feature owns names that feature (`feature`) and the reason it gave (`reason`), so a report
 * can group the coins that left by place.
 */
class CreditCoinsActorAndPlaceTest extends TestCase
{
    use DatabaseTransactions;
    use FakeCreditManifests;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeCreditManifests(['events' => ['weekly_cp', 'weekly_star']]);
        PanelSlots::register(CoinCreditReasons::PLACE, 'weekly-star', 'events', ['type' => 'weekly_star']);
    }

    protected function tearDown(): void
    {
        PanelSlots::forget(CoinCreditReasons::PLACE, 'weekly-star');
        $this->forgetFakeCreditManifests();
        parent::tearDown();
    }

    private function user(): User
    {
        $id = DB::table('users')->insertGetId(['name' => 'ca-' . uniqid(), 'uid' => 'CA' . random_int(1000000, 9999999), 'type_user' => 0, 'coin_balance' => 0, ...NewGiftFlag::zero(), 'created_at' => now(), 'updated_at' => now()]);

        return User::findOrFail($id);
    }

    private function admin(): int
    {
        return (int) DB::table('admin_users')->insertGetId(['email' => 'ca-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'name' => 'QA', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
    }

    /** @return list<object> the two legs of the user's last ledger line */
    private function legs(User $u): array
    {
        $line = DB::table(CoinLedger::TABLE)->where('user_id', $u->id)->orderByDesc('id')->first();

        return DB::table(CoinLedger::TABLE)->where('txn_id', $line->txn_id)->orderBy('leg_no')->get()->all();
    }

    public function test_the_admin_who_issued_the_coins_is_on_both_legs_of_the_line(): void
    {
        $u = $this->user();
        $admin = $this->admin();

        FeatureCalls::call('wallet.credit_coins', null, $u, 10, 'weekly-star', null, $admin);

        $this->assertSame([$admin, $admin], array_map(fn ($l) => (int) $l->actor_admin_id, $this->legs($u)));
    }

    public function test_without_an_admin_the_column_stays_empty_and_a_bad_admin_is_refused(): void
    {
        $u = $this->user();
        FeatureCalls::call('wallet.credit_coins', null, $u, 10, 'weekly-star');
        $this->assertSame([null, null], array_map(fn ($l) => $l->actor_admin_id, $this->legs($u)));

        $before = (int) DB::table('users')->where('id', $u->id)->value('coin_balance');
        foreach ([0, -3, '7', 1.5, true] as $bad) {
            try {
                FeatureCalls::call('wallet.credit_coins', null, $u, 10, 'weekly-star', null, $bad);
                $this->fail('a bad admin id was taken: ' . var_export($bad, true));
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame($before, (int) DB::table('users')->where('id', $u->id)->value('coin_balance'), 'nothing was credited');
    }

    public function test_an_admin_nobody_holds_is_refused_and_nothing_is_credited(): void
    {
        $u = $this->user();
        $missing = (int) DB::table('admin_users')->max('id') + 1000;

        try {
            FeatureCalls::call('wallet.credit_coins', null, $u, 10, 'weekly-star', null, $missing);
            $this->fail('an admin that does not exist was named');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('does not exist', $e->getMessage());
        }

        $this->assertSame(0, (int) DB::table('users')->where('id', $u->id)->value('coin_balance'));
        $this->assertSame(0, DB::table(CoinLedger::TABLE)->where('user_id', $u->id)->count());
    }

    public function test_an_admin_that_was_deleted_is_refused_like_one_nobody_holds(): void
    {
        $u = $this->user();
        $admin = $this->admin();
        DB::table('admin_users')->where('id', $admin)->update(['deleted_at' => now()]);

        try {
            FeatureCalls::call('wallet.credit_coins', null, $u, 10, 'weekly-star', null, $admin);
            $this->fail('a deleted admin issued coins');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('does not exist', $e->getMessage());
        }

        $this->assertSame(0, (int) DB::table('users')->where('id', $u->id)->value('coin_balance'));
        $this->assertSame(0, DB::table(CoinLedger::TABLE)->where('user_id', $u->id)->count());

        DB::table('admin_users')->where('id', $admin)->update(['deleted_at' => null]);
        FeatureCalls::call('wallet.credit_coins', null, $u, 10, 'weekly-star', null, $admin);
        $this->assertSame(10, (int) DB::table('users')->where('id', $u->id)->value('coin_balance'), 'the same admin, restored, issues');
    }

    public function test_a_type_that_more_than_one_feature_lists_is_issued_under_the_wallet_with_the_type_as_the_reason(): void
    {
        $this->fakeCreditManifests(['events' => ['weekly_star'], 'other_feature' => ['weekly_star']]);
        $u = $this->user();

        CoinCredit::credit($u, 5, UserCoinLogType::WEEKLY_STAR);

        [$user, $other] = $this->legs($u);
        $this->assertSame(['wallet', 'weekly_star'], [$user->feature, $user->reason], 'two owners: nobody is the place, the wallet is');
        $this->assertSame(['wallet', 'weekly_star'], [$other->feature, $other->reason]);
    }

    public function test_the_credit_door_itself_takes_the_admin(): void
    {
        $u = $this->user();

        CoinCredit::credit($u, 5, UserCoinLogType::WEEKLY_CP, null, null, null, null, 9);

        $this->assertSame([9, 9], array_map(fn ($l) => (int) $l->actor_admin_id, $this->legs($u)));
    }

    public function test_a_line_of_a_type_a_feature_owns_names_that_feature_and_the_reason_it_gave(): void
    {
        $u = $this->user();

        FeatureCalls::call('wallet.credit_coins', null, $u, 10, 'weekly-star', null, $this->admin());
        [$user, $other] = $this->legs($u);

        $this->assertSame(['events', 'weekly-star', 'weekly_star'], [$user->feature, $user->reason, $user->legacy_type], 'the owner of the type, the reason of the call, the type kept as it was');
        $this->assertSame(['events', 'weekly-star'], [$other->feature, $other->reason]);
    }

    public function test_a_direct_credit_names_the_owner_and_the_type_as_the_reason(): void
    {
        $u = $this->user();

        CoinCredit::credit($u, 5, UserCoinLogType::WEEKLY_CP);

        $this->assertSame(['events', 'weekly_cp'], [$this->legs($u)[0]->feature, $this->legs($u)[0]->reason]);
    }

    public function test_a_type_of_the_wallet_stays_the_wallets(): void
    {
        $u = $this->user();

        CoinCredit::credit($u, 5, UserCoinLogType::ADMIN_CHARGES);

        $this->assertSame('wallet', $this->legs($u)[0]->feature);
    }

    /** every credit type a feature of this repository lists in its feature.json is issued under that feature */
    public function test_every_type_a_feature_lists_is_issued_under_its_feature(): void
    {
        $lists = [];
        foreach (glob(base_path('Modules/*/feature.json')) ?: [] as $file) {
            $manifest = json_decode((string) file_get_contents($file), true) ?: [];
            if (isset($manifest['slug'])) {
                $lists[$manifest['slug']] = CoinCreditReasons::typesOf($manifest);
            }
        }
        $this->fakeCreditManifests(array_filter($lists));
        $owners = [];
        foreach ($lists as $slug => $types) {
            foreach ($types as $type) {
                $owners[$type][] = $slug;
            }
        }
        $checked = 0;
        foreach ($owners as $type => $slugs) {
            $case = UserCoinLogType::tryFrom($type);
            if (count($slugs) !== 1 || $case === null || ! CoinCreditReasons::creditable($case)) {
                continue;
            }
            $u = $this->user();
            CoinCredit::credit($u, 1, $case);
            $this->assertSame($slugs[0], $this->legs($u)[0]->feature, "the type {$type} is issued under {$slugs[0]}");
            $checked++;
        }
        $this->assertGreaterThanOrEqual(5, $checked, 'the types of the features that list them were all tried');
    }
}
