<?php

namespace Modules\AgencyApp\Tests\Feature\Ports;

use App\Admin\Support\HandleActionRegistry;
use App\Models\User;
use App\Support\FeatureCalls;
use App\Support\FeatureModels;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AgencyApp\Entities\Agency;
use Modules\AgencyApp\Entities\AgencyUserJob;
use Modules\AgencyApp\Entities\ExchangeLog;
use Modules\AgencyApp\Support\PaymentGatewayCalls;
use Modules\PaymentGateways\Support\HostAgencies;
use Modules\PaymentGateways\Support\HostAgencyWallet;
use Modules\PaymentGateways\Support\UserEarnings;
use Tests\TestCase;

/**
 * The payment gateways ask the agencies (a host agency's wallet, the host agency directory, a user's earnings row, the exchange log
 * report) through feature calls. With both features installed each name must answer what the class it replaced answered, over real
 * rows, through the classes the payment gateways really call.
 */
class PaymentGatewayCallsTest extends TestCase
{
    use DatabaseTransactions;

    private function agency(int $type = 1, array $over = []): int
    {
        Schema::disableForeignKeyConstraints();
        $id = DB::table('agencies')->insertGetId(array_merge([
            'type' => $type, 'name' => 'PGC-' . uniqid(), 'country_id' => 0, 'app_owner_id' => User::factory()->create()->id,
            'phone' => (string) random_int(10000000, 99999999), 'phone_code' => '+20', 'status' => 1, 'is_frozen' => 0, 'coins' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ], $over));
        Schema::enableForeignKeyConstraints();

        return $id;
    }

    private function wallet(int $agencyId, float $balance, float $cut = 0, float $pending = 0): void
    {
        DB::table('agency_wallets')->insert(['agency_id' => $agencyId, 'balance' => $balance, 'cut_amount' => $cut, 'pending_amount' => $pending, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function walletRow(int $agencyId): object
    {
        return DB::table('agency_wallets')->where('agency_id', $agencyId)->first();
    }

    public function test_every_name_the_payment_gateways_ask_is_answered_by_the_agencies(): void
    {
        $names = [
            'host_agency_wallet.available', 'host_agency_wallet.reserve', 'host_agency_wallet.settle_reservation', 'host_agency_wallet.adjust_paid',
            'host_agencies.search', 'host_agencies.find', 'host_agencies.find_active', 'host_agencies.card', 'host_agencies.average_coins',
            'user_earnings.has_row', 'user_earnings.cut',
        ];
        $owners = FeatureCalls::registered();
        foreach ($names as $name) {
            $this->assertSame('agencies', $owners[$name] ?? null, "{$name} is not answered by the agencies feature");
            $this->assertTrue(FeatureCalls::has($name));
        }
    }

    public function test_the_available_money_is_balance_minus_cut_minus_held_and_zero_without_a_wallet(): void
    {
        $withWallet = $this->agency();
        $this->wallet($withWallet, 100, 10, 5);
        $without = $this->agency();

        $this->assertSame(85.0, HostAgencyWallet::available($withWallet));
        $this->assertSame(0.0, HostAgencyWallet::available($without));
        $this->assertSame(0.0, HostAgencyWallet::available(987654321));
    }

    public function test_a_reservation_holds_money_and_a_refused_one_gives_it_back(): void
    {
        $id = $this->agency();
        $this->wallet($id, 100);

        HostAgencyWallet::reserve($id, 30, 'agency_owner', 77);
        $this->assertEquals(30, $this->walletRow($id)->pending_amount);
        $this->assertSame(70.0, HostAgencyWallet::available($id));

        HostAgencyWallet::settleReservation($id, 30, false, 'agency_owner', 77);
        $this->assertEquals(0, $this->walletRow($id)->pending_amount);
        $this->assertEquals(0, $this->walletRow($id)->cut_amount);
        $this->assertSame(100.0, HostAgencyWallet::available($id));
    }

    public function test_an_approved_reservation_is_spent(): void
    {
        $id = $this->agency();
        $this->wallet($id, 100);

        HostAgencyWallet::reserve($id, 40, 'agency_owner', 78);
        HostAgencyWallet::settleReservation($id, 40, true, 'agency_owner', 78);

        $row = $this->walletRow($id);
        $this->assertEquals(0, $row->pending_amount);
        $this->assertEquals(40, $row->cut_amount);
        $this->assertSame(60.0, HostAgencyWallet::available($id));
    }

    public function test_a_charge_from_the_agency_wallet_spends_it_and_leaves_a_ledger_line(): void
    {
        $id = $this->agency();
        $this->wallet($id, 100);

        HostAgencyWallet::adjustPaid($id, 25, 'host_agency_charge', 5);

        $this->assertEquals(25, $this->walletRow($id)->cut_amount);
        $this->assertSame(75.0, HostAgencyWallet::available($id));
        $this->assertSame(1, DB::table('agency_wallet_logs')->where('agency_id', $id)->count());
    }

    public function test_a_shipping_agency_has_no_dollar_wallet_to_reserve_from(): void
    {
        $shipping = $this->agency(2);
        $this->wallet($shipping, 100);

        $this->expectException(\RuntimeException::class);
        try {
            HostAgencyWallet::reserve($shipping, 10, 'agency_owner', 1);
        } finally {
            $this->assertEquals(0, $this->walletRow($shipping)->pending_amount);
        }
    }

    public function test_the_host_agency_picker_lists_name_and_id_of_host_agencies_that_match(): void
    {
        $key = 'PGCSEARCH' . random_int(1000, 9999);
        $one = $this->agency(1, ['name' => $key . '-one']);
        $this->agency(1, ['name' => 'other-' . uniqid()]);

        $page = HostAgencies::search($key, 1, 10);

        $this->assertSame(1, $page->total());
        $this->assertSame($one, (int) $page->items()[0]->id);
        $this->assertSame($key . '-one - ' . $one, $page->items()[0]->name);
    }

    public function test_a_host_agency_is_found_by_id_and_a_shipping_agency_is_not(): void
    {
        $host = $this->agency(1);
        $shipping = $this->agency(2);

        $this->assertSame($host, (int) HostAgencies::find($host)?->id);
        $this->assertNull(HostAgencies::find($shipping), 'the host agency scope hides the shipping agency');
        $this->assertNull(HostAgencies::find(987654321));
    }

    public function test_only_an_active_host_agency_is_found_active(): void
    {
        $active = $this->agency(1, ['status' => 1]);
        $waiting = $this->agency(1, ['status' => 0]);

        $this->assertSame($active, (int) HostAgencies::findActive($active)?->id);
        $this->assertSame($active, (int) HostAgencies::findActive((string) $active)?->id);
        $this->assertNull(HostAgencies::findActive($waiting));
        $this->assertNull(HostAgencies::findActive(null));
    }

    public function test_the_card_of_an_agency_is_the_agency_resource(): void
    {
        $id = $this->agency(1);

        $card = HostAgencies::card(Agency::query()->find($id));

        $this->assertInstanceOf(\Modules\AgencyApp\Transformers\Api\V1\AgencyResource::class, $card);
        $this->assertInstanceOf(JsonResource::class, $card);
    }

    public function test_the_average_coins_of_host_agencies_follows_the_scope_and_is_zero_with_none(): void
    {
        $a = $this->agency(1, ['coins' => 100]);
        $b = $this->agency(1, ['coins' => 300]);

        $this->assertSame(200.0, (float) HostAgencies::averageCoins(fn ($q) => $q->whereIn('id', [$a, $b])));
        $this->assertSame(0.0, (float) HostAgencies::averageCoins(fn ($q) => $q->whereIn('id', [987654321])));
    }

    public function test_a_user_has_an_earnings_row_only_when_one_exists_and_the_cut_lands_on_the_latest(): void
    {
        $with = User::factory()->create();
        $without = User::factory()->create();
        $row = fn (int $month, float $cut) => DB::table('user_target_earnings')->insertGetId([
            'user_id' => $with->id, 'month' => $month, 'year' => 2026, 'user_agency_id' => 1, 'hours' => '0/0', 'days' => '0/0',
            'earning_usd' => 50, 'agency_earning_usd' => 0, 'db' => 0, 'app_profit' => 0, 'cut_amount' => $cut, 'diamond' => '0 / 0', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $old = $row(1, 0);
        $latest = $row(2, 1.5);

        $this->assertTrue(UserEarnings::hasRow($with->id));
        $this->assertFalse(UserEarnings::hasRow($without->id));

        UserEarnings::cut($with->id, 4);

        $this->assertEquals(5.5, DB::table('user_target_earnings')->where('id', $latest)->value('cut_amount'));
        $this->assertEquals(0, DB::table('user_target_earnings')->where('id', $old)->value('cut_amount'));
    }

    public function test_the_exchange_log_report_reads_its_model_and_its_delete_permission_from_the_agencies(): void
    {
        $this->assertSame(ExchangeLog::class, FeatureModels::of('exchange_log'));
        $this->assertSame('charger-reports', HandleActionRegistry::deletePermissions()[ExchangeLog::class] ?? null);
        $this->assertSame('agencies', HandleActionRegistry::listedBy('deletePermissions', ExchangeLog::class));
    }

    public function test_an_agency_lists_its_payment_methods_through_the_two_relations(): void
    {
        $agency = new Agency();

        $mine = $agency->paymentGateways();
        $this->assertInstanceOf(BelongsToMany::class, $mine);
        $this->assertSame('user_payment_gateways', $mine->getTable());
        $this->assertSame('user_payment_gateways.user_id', $mine->getQualifiedForeignPivotKeyName());
        $this->assertSame('user_payment_gateways.payment_gateway_id', $mine->getQualifiedRelatedPivotKeyName());

        $theirs = $agency->AgencypaymentGateways();
        $this->assertSame('user_payment_gateways.agency_id', $theirs->getQualifiedForeignPivotKeyName());
        $this->assertSame(\Modules\PaymentGateways\Entities\PaymentGateway::class, get_class($theirs->getRelated()));
    }

    public function test_the_shipping_agency_reads_its_admins_from_the_agencies_when_the_entity_does_not_define_them(): void
    {
        $stub = new class extends Model {
            protected $table = 'agencies';
        };
        PaymentGatewayCalls::registerShippingAgencyRelations($stub::class);

        $admins = (new $stub)->admins();

        $this->assertInstanceOf(HasMany::class, $admins);
        $this->assertInstanceOf(AgencyUserJob::class, $admins->getRelated());
        $this->assertStringContainsString('`type` = ?', $admins->toSql());
        $this->assertContains('requestManger', $admins->getBindings());
        $this->assertSame('agency_user_jobs.agency_id', $admins->getQualifiedForeignKeyName());
    }
}
