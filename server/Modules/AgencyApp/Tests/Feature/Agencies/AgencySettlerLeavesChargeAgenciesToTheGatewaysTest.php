<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Tests\Feature\Agencies;

use App\Support\Account\AccountForfeitRefused;
use App\Support\Account\AccountForfeiters;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AgencyApp\Services\Agencies\AgencySettler;
use Modules\PaymentGateways\Support\ChargeAgencyAccountSettler;
use Modules\Wallet\Services\Ledger\CoinLedger;
use Modules\Wallet\Services\Ledger\ForfeitCall;
use Modules\Wallet\Support\CoinRate;
use Tests\TestCase;

/**
 * Two features settle the subject `agency` on one table: the agencies' AgencySettler and the payment gateways' ChargeAgencyAccountSettler. A charge
 * agency (agencies.type = 2) is the gateways' alone: on int the agencies' settler ran first, recorded the coins under its own key (feature agencies) and
 * zeroed them, so the gateways' settler found nothing (Fady's three red PG tests, Youssef 11-26). Both settlers are registered and the wallet's ledger is
 * the real one.
 */
final class AgencySettlerLeavesChargeAgenciesToTheGatewaysTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        if (! Schema::hasColumn('agencies', 'pending_coins') || ! Schema::hasTable(CoinLedger::TABLE) || ! class_exists(ChargeAgencyAccountSettler::class)) {
            $this->markTestSkipped('needs the payment gateways and the wallet installed.');
        }
        (new CoinRate())->change(10000, '10000', 1);
    }

    private function agency(int $type, int $coins, int $pending = 0): int
    {
        return (int) DB::table('agencies')->insertGetId(['name' => 'QA-AS-' . uniqid(), 'app_owner_id' => null, 'type' => $type, 'is_frozen' => 0, 'coins' => $coins, 'pending_coins' => $pending, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** @return list<object> the profit lines on the agency's own account */
    private function lines(int $agency): array
    {
        return DB::table(CoinLedger::TABLE)->where('class', 'burn_forfeit')->where('leg_no', 1)->where('account_kind', 'agency')->where('account_ref', (string) $agency)->get(['amount', 'reason', 'idempotency_key', 'feature', 'user_id'])->all();
    }

    private function gatewaysKey(int $agency): string
    {
        return ForfeitCall::key($agency, 'payment_gateways', "charge_agency_{$agency}_coins", null, 'agency');
    }

    private function coins(int $agency): int
    {
        return (int) DB::table('agencies')->where('id', $agency)->value('coins');
    }

    private function assertTheGatewaysLineOnly(int $agency, int $coins): void
    {
        $lines = $this->lines($agency);
        $this->assertCount(1, $lines, 'one line for the charge agency');
        $this->assertSame([-$coins, "account_deleted_charge_agency_{$agency}_coins", $this->gatewaysKey($agency), null], [(int) $lines[0]->amount, $lines[0]->reason, $lines[0]->idempotency_key, $lines[0]->user_id]);
        $this->assertSame(0, DB::table(CoinLedger::TABLE)->where('idempotency_key', 'like', "forfeit:agency:{$agency}:%:agencies:%")->count(), 'no line of the agencies feature');
        $this->assertSame(0, $this->coins($agency));
    }

    /** RED on int: the agencies' settler recorded the charge agency's coins under forfeit:agency:<id>:1:agencies:agency_coins_<id> */
    public function test_a_deleted_charge_agency_is_one_line_of_the_gateways(): void
    {
        $agency = $this->agency(2, 7345);

        app(AccountForfeiters::class)->run('agency', $agency);

        $this->assertTheGatewaysLineOnly($agency, 7345);
    }

    public function test_a_charge_agency_with_coins_held_for_a_withdrawal_is_refused_and_keeps_them(): void
    {
        $agency = $this->agency(2, 5000, 1200);

        try {
            app(AccountForfeiters::class)->run('agency', $agency);
            $this->fail('the delete of a charge agency with a held withdrawal is refused');
        } catch (AccountForfeitRefused) {
        }

        $this->assertSame(5000, $this->coins($agency));
        $this->assertSame(1200, (int) DB::table('agencies')->where('id', $agency)->value('pending_coins'));
        $this->assertSame([], $this->lines($agency));
    }

    public function test_the_gateways_registered_first_is_the_same_one_line(): void
    {
        $forfeiters = new AccountForfeiters();
        ChargeAgencyAccountSettler::register($forfeiters);
        $forfeiters->register(AgencySettler::FEATURE, 'agency', new AgencySettler());
        $forfeiters->gone(AgencySettler::FEATURE, 'agency', fn (int $id): bool => AgencySettler::gone($id));
        $this->app->instance(AccountForfeiters::class, $forfeiters);
        $this->assertSame(['payment_gateways', 'agencies'], $forfeiters->featuresFor('agency'));
        $agency = $this->agency(2, 640);

        $forfeiters->run('agency', $agency);

        $this->assertTheGatewaysLineOnly($agency, 640);
    }

    /** @return array<string, array{int}> */
    public static function notChargeTypes(): array
    {
        return ['a host agency' => [1], 'an odd type, still settled' => [0]];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('notChargeTypes')]
    public function test_any_other_agency_is_one_line_of_the_agencies_and_none_of_the_gateways(int $type): void
    {
        $agency = $this->agency($type, 900);

        app(AccountForfeiters::class)->run('agency', $agency);

        $lines = $this->lines($agency);
        $this->assertCount(1, $lines);
        $this->assertSame([-900, "account_deleted_agency_coins_{$agency}", AgencySettler::key($agency, "agency_coins_{$agency}"), null], [(int) $lines[0]->amount, $lines[0]->reason, $lines[0]->idempotency_key, $lines[0]->user_id]);
        $this->assertSame(0, DB::table(CoinLedger::TABLE)->where('idempotency_key', $this->gatewaysKey($agency))->count(), 'the gateways write nothing for it');
        $this->assertSame(0, $this->coins($agency));
    }

    /** RED on int: gone() answered true for a deleted charge agency, so a late settling of the agencies opened on it */
    public function test_a_deleted_charge_agency_is_never_the_agencies_to_settle_late(): void
    {
        $agency = $this->agency(2, 0);
        DB::table('agencies')->where('id', $agency)->update(['deleted_at' => now()]);
        $host = $this->agency(1, 0);
        DB::table('agencies')->where('id', $host)->update(['deleted_at' => now()]);

        $this->assertFalse(AgencySettler::gone($agency));
        $this->assertTrue(AgencySettler::gone($host), 'a deleted host agency is gone');
        $this->assertTrue(AgencySettler::gone(2_000_000_000), 'a row removed for good is gone');

        $ran = false;
        try {
            app(AccountForfeiters::class)->late(AgencySettler::FEATURE, 'agency', $agency, function () use (&$ran) {
                $ran = true;
            });
            $this->fail('no late settling of the agencies opens on a charge agency');
        } catch (\LogicException) {
        }
        $this->assertFalse($ran);

        $walletRows = DB::table('agency_wallets')->where('agency_id', $agency)->count();
        FeatureCalls::call('agency.credit_commission', null, $agency, 12.5, 'agency_owner', 1, 'qa-op-' . uniqid(), null);
        $this->assertSame([], $this->lines($agency), 'a commission for a charge agency writes no line');
        $this->assertSame($walletRows, DB::table('agency_wallets')->where('agency_id', $agency)->count());
    }

    /** an agency has one settling round (ForfeitCall::roundOf): a second delete with other coins is the same key, refused, nothing written (Youssef 11-26, (a)) */
    public function test_a_second_delete_with_another_amount_is_refused_pins_current_behaviour(): void
    {
        // if a restore of a charge agency is ever added, the key must take a round, or its second delete stays refused forever
        $agency = $this->agency(2, 1500);
        app(AccountForfeiters::class)->run('agency', $agency);
        DB::table('agencies')->where('id', $agency)->update(['deleted_at' => now()]);
        DB::table('agencies')->where('id', $agency)->update(['deleted_at' => null, 'coins' => 800]);

        try {
            app(AccountForfeiters::class)->run('agency', $agency);
            $this->fail('the second delete with other coins is refused');
        } catch (AccountForfeitRefused) {
        }

        $this->assertSame(800, $this->coins($agency), 'the coins stay');
        $lines = $this->lines($agency);
        $this->assertCount(1, $lines, 'no line is written');
        $this->assertSame(-1500, (int) $lines[0]->amount);
    }
}
