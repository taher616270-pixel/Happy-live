<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature;

use App\Support\Account\AccountForfeitRefused;
use App\Support\Account\AccountForfeiters;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The owner's rule (2026-11-13): what a deleted account held becomes the app's profit and is recorded. A charge agency (agencies.type = 2) holds coins in
 * agencies.coins; its settler (subject `agency` of AccountForfeiters) zeroes them, with the coins held for withdrawals, and records them through the
 * wallet's `wallet.record_forfeit`, which it REQUIRES. The wallet's call here is a stand-in that keeps what it was given (its own ledger tests are the
 * wallet's); the balance, the zeroing, the refusal and the repeat are the real ones.
 */
final class ChargeAgencyAccountSettlerTest extends TestCase
{
    use DatabaseTransactions;

    /** @var list<array<int,mixed>> */
    private array $recorded = [];

    private ?array $savedCalls = null;

    protected function setUp(): void
    {
        parent::setUp();
        if (! Schema::hasTable('agencies') || ! Schema::hasColumn('agencies', 'pending_coins')) {
            $this->markTestSkipped('agencies.coins / pending_coins are the payment gateways\' columns: install it first.');
        }
        $this->savedCalls = (new \ReflectionProperty(FeatureCalls::class, 'calls'))->getValue();
        $this->standIn();
    }

    protected function tearDown(): void
    {
        (new \ReflectionProperty(FeatureCalls::class, 'calls'))->setValue(null, $this->savedCalls ?? []);
        parent::tearDown();
    }

    private function standIn(): void
    {
        FeatureCalls::register('wallet.record_forfeit', 'wallet', function (mixed ...$args): string {
            $this->recorded[] = $args;

            return 'txn-' . count($this->recorded);
        });
    }

    private function walletAbsent(): void
    {
        $p = new \ReflectionProperty(FeatureCalls::class, 'calls');
        $calls = $p->getValue();
        unset($calls['wallet.record_forfeit']);
        $p->setValue(null, $calls);
    }

    private function owner(): int
    {
        return (int) DB::table('users')->insertGetId(['name' => 'ca-' . uniqid(), 'uid' => 'CA' . random_int(1000000, 9999999), 'type_user' => 0, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function agency(?int $owner, int $coins, int $pending = 0, int $type = 2): int
    {
        return (int) DB::table('agencies')->insertGetId(['name' => 'QA-CA-' . uniqid(), 'app_owner_id' => $owner, 'type' => $type, 'is_frozen' => 0, 'coins' => $coins, 'pending_coins' => $pending, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function balance(int $agency): array
    {
        $r = DB::table('agencies')->where('id', $agency)->first(['coins', 'pending_coins']);

        return [(int) $r->coins, (int) $r->pending_coins];
    }

    public function test_the_feature_declares_the_settler_and_registers_it(): void
    {
        $m = json_decode((string) file_get_contents(base_path('Modules/PaymentGateways/feature.json')), true);
        $this->assertSame(['user', 'agency'], $m['account_settlers']);
        $this->assertContains('agencies', $m['slots']['data']['tables']);
        $this->assertContains('payment_gateways', app(AccountForfeiters::class)->featuresFor('agency'));
    }

    public function test_a_deleted_charge_agency_gives_all_its_coins_to_the_app_and_is_left_with_zero(): void
    {
        $owner = $this->owner();
        $agency = $this->agency($owner, 5000);

        $done = app(AccountForfeiters::class)->run('agency', $agency);

        $this->assertSame([0, 0], $this->balance($agency), 'the balance is zero');
        $this->assertCount(1, $this->recorded);
        $this->assertSame([null, 'coins', 5000, "account_deleted_charge_agency_{$agency}_coins", "forfeit:agency:{$agency}:1:payment_gateways:charge_agency_{$agency}_coins"], $this->recorded[0], 'the profit is the whole balance, on the agency account, no user given');
        $mine = array_values(array_filter($done, fn ($r) => $r['feature'] === 'payment_gateways'));
        $this->assertSame([['feature' => 'payment_gateways', 'kind' => "charge_agency_{$agency}_coins", 'unit' => 'coins', 'amount' => 5000]], $mine);
    }

    public function test_twice_is_once(): void
    {
        $owner = $this->owner();
        $agency = $this->agency($owner, 700);

        app(AccountForfeiters::class)->run('agency', $agency);
        app(AccountForfeiters::class)->run('agency', $agency);

        $this->assertCount(1, $this->recorded, 'the emptied agency writes nothing the second time');
        $this->assertSame([0, 0], $this->balance($agency));
    }

    public function test_with_the_wallet_absent_the_delete_is_refused_and_the_coins_stay(): void
    {
        $owner = $this->owner();
        $agency = $this->agency($owner, 900);
        $this->walletAbsent();

        try {
            app(AccountForfeiters::class)->run('agency', $agency);
            $this->fail('the delete must be refused');
        } catch (AccountForfeitRefused) {
        }

        $this->assertSame([900, 0], $this->balance($agency), 'nothing was zeroed without its line');
        $this->assertSame([], $this->recorded);
    }

    public function test_a_wallet_that_fails_refuses_the_delete_and_the_zeroing_is_rolled_back(): void
    {
        $owner = $this->owner();
        $agency = $this->agency($owner, 900);
        FeatureCalls::register('wallet.record_forfeit', 'wallet', function (): never {
            throw new \RuntimeException('ledger down');
        });

        try {
            app(AccountForfeiters::class)->run('agency', $agency);
            $this->fail('the delete must be refused');
        } catch (AccountForfeitRefused) {
        }

        $this->assertSame([900, 0], $this->balance($agency));
    }

    public function test_an_agency_with_coins_and_no_owner_is_recorded_on_its_own_account(): void
    {
        $agency = $this->agency(null, 300);

        app(AccountForfeiters::class)->run('agency', $agency);

        $this->assertSame([0, 0], $this->balance($agency));
        $this->assertCount(1, $this->recorded);
        $this->assertSame(300, $this->recorded[0][2]);
    }

    public function test_an_agency_with_nothing_writes_nothing(): void
    {
        $agency = $this->agency($this->owner(), 0);

        $this->assertSame([], array_filter(app(AccountForfeiters::class)->run('agency', $agency), fn ($r) => $r['feature'] === 'payment_gateways'));
        $this->assertSame([], $this->recorded);
    }

    public function test_a_host_agency_is_not_this_features_balance(): void
    {
        $agency = $this->agency($this->owner(), 4000, 0, 1);

        $done = app(AccountForfeiters::class)->run('agency', $agency);

        // the agencies feature settles a host agency (type 1) when it is installed, so the balance and the other features' lines are not this test's business
        $this->assertSame([], array_values(array_filter($done, fn ($r) => $r['feature'] === 'payment_gateways')), 'this feature settles nothing of a host agency');
        $mine = array_filter($this->recorded, fn ($r) => str_contains((string) ($r[4] ?? ''), ':payment_gateways:'));
        $this->assertSame([], array_values($mine), 'this feature records no ledger line for a host agency');
    }

    public function test_a_second_agency_of_the_same_owner_gets_its_own_line(): void
    {
        $owner = $this->owner();
        $first = $this->agency($owner, 500);
        app(AccountForfeiters::class)->run('agency', $first);
        DB::table('agencies')->where('id', $first)->update(['deleted_at' => now(), 'app_owner_id' => null]);
        $second = $this->agency($owner, 500);

        app(AccountForfeiters::class)->run('agency', $second);

        $this->assertCount(2, $this->recorded);
        $this->assertNotSame($this->recorded[0][4], $this->recorded[1][4], 'the same owner and amount again must not be the same ledger line');
    }

    public function test_a_pending_withdrawal_refuses_the_panel_delete_naming_the_amount_and_nothing_changes(): void
    {
        $agency = $this->agency($this->owner(), 5000, 1200);

        try {
            app(AccountForfeiters::class)->run('agency', $agency);
            $this->fail('the delete must be refused');
        } catch (AccountForfeitRefused $e) {
            $this->assertStringContainsString('1,200', $e->getMessage());
        }

        $this->assertSame([5000, 1200], $this->balance($agency));
        $this->assertSame([], $this->recorded);
    }

    public function test_a_user_who_owns_a_live_charge_agency_is_not_deleted(): void
    {
        $owner = $this->owner();
        $this->agency($owner, 0);

        try {
            app(AccountForfeiters::class)->run('user', $owner);
            $this->fail('the delete must be refused');
        } catch (AccountForfeitRefused $e) {
            $this->assertStringContainsString('charge agency', $e->getMessage());
        }
    }

    public function test_a_user_with_no_live_charge_agency_is_deleted_as_before(): void
    {
        $forfeiters = app(AccountForfeiters::class);
        $plain = $this->owner();
        $host = $this->owner();
        $this->agency($host, 100, 0, 1);
        $gone = $this->owner();
        $this->agency($gone, 100, 0, 2);
        DB::table('agencies')->where('app_owner_id', $gone)->update(['deleted_at' => now(), 'coins' => 0]);

        foreach ([$plain, $host, $gone] as $u) {
            $this->assertIsArray($forfeiters->run('user', $u));
        }
    }
}
