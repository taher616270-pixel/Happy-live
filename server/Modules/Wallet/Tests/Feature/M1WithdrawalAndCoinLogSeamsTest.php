<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature;

use Modules\Wallet\Exceptions\NotInfMoneyException;
use Modules\Wallet\Helpers\CoinHelper;
use Modules\Wallet\Entities\CoinLog;
use Modules\PaymentGateways\Entities\ShippingAgency;
use App\Models\User;
use Modules\AgencyApp\Services\AgencyWalletHelper;
use Modules\Wallet\Support\ChargeActors;
use Modules\Wallet\Support\CoinLogOwners;
use Modules\Wallet\Support\WithdrawalSource;
use Modules\Wallet\Support\WithdrawalSources;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Wallet\Helpers\WalletHelper;
use Tests\TestCase;

/**
 * M1 (wave 6), MONEY: the three places where the wallet used to call an agencies class and now asks a registered seam.
 *  - createWithdrawal reserves on the source INSIDE its own transaction, after the withdrawal row is written, and a source that
 *    refuses rolls the row back; a source nobody registered is refused before anything is written;
 *  - applyCoinLog credits a shipping agency through CoinLogOwners (locked, atomic increment, once) and credits an owner nobody
 *    registered not at all;
 *  - ChargeActors reads agencies through the reader the agencies feature sets.
 */
final class M1WithdrawalAndCoinLogSeamsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (! \Illuminate\Support\Facades\Schema::hasTable('agencies')) {
            $this->markTestSkipped('the agencies feature owns the agency side of these seams');
        }
    }

    use DatabaseTransactions;
    use \Modules\AgencyApp\Tests\Concerns\RestoresM1Registries;

    protected function tearDown(): void
    {
        $this->restoreM1Registries();
        parent::tearDown();
    }

    private function typeId(): int
    {
        return DB::table('payment_withdraw_types')->insertGetId([
            'name' => 'M1-METHOD', 'name_en' => 'M1-METHOD', 'min_value' => 1,
            'exchange_rate' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function adminRow(): int
    {
        return DB::table('admin_users')->insertGetId([
            'email' => 'm1-bd-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'M1-BD',
            'type' => 'bd', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function agencyRow(int $type): int
    {
        return DB::table('agencies')->insertGetId(['name' => 'M1-A-' . Str::random(6), 'type' => $type, 'coins' => 0, 'is_frozen' => 0, 'app_owner_id' => null, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function makeSpy(string $key, ?\Throwable $failWith = null): object
    {
        return new class($key, $failWith) implements WithdrawalSource {
            public array $calls = [];

            public function __construct(private string $key, private ?\Throwable $failWith) {}

            public function key(): string
            {
                return $this->key;
            }

            public function requesterSourceId(User $user): ?int
            {
                return null;
            }

            public function reserve(int $sourceId, int|float|string $amount, int $withdrawalId): void
            {
                $this->calls[] = [
                    'reserve', $sourceId, (string) $amount, $withdrawalId,
                    'rowThere' => DB::table('user_withdrawals')->where('id', $withdrawalId)->exists(),
                    'inTransaction' => DB::transactionLevel() >= 2,
                ];
                if ($this->failWith) {
                    throw $this->failWith;
                }
            }

            public function settle(int $sourceId, int|float|string $amount, bool $approved, int $withdrawalId): void {}
        };
    }

    public function test_a_bd_withdrawal_reserves_on_the_registered_source_inside_the_transaction_after_the_row_is_written(): void
    {
        $spy = $this->makeSpy('bd');
        WithdrawalSources::flush();
        WithdrawalSources::register($spy, 'qa');

        $bd = $this->adminRow();
        $w = WalletHelper::createWithdrawal(0, 25, $this->typeId(), [], null, $bd);

        $this->assertSame(1, count($spy->calls));
        $this->assertSame(['reserve', $bd, '25', (int) $w->id], array_slice($spy->calls[0], 0, 4));
        $this->assertTrue($spy->calls[0]['rowThere'], 'the hold is placed after the withdrawal row exists');
        $this->assertTrue($spy->calls[0]['inTransaction'], 'and inside the withdrawal\'s own transaction');
        $this->assertSame($bd, (int) $w->bd_id);
        $this->assertNull($w->user_id);
        $this->assertSame('pending', $w->status);
    }

    public function test_an_agency_withdrawal_reserves_on_the_registered_agency_source(): void
    {
        $user = User::factory()->create();
        $spy = $this->makeSpy('agency');
        WithdrawalSources::flush();
        WithdrawalSources::register($spy, 'qa');

        $agency = $this->agencyRow(1);
        $w = WalletHelper::createWithdrawal($user->id, 12.5, $this->typeId(), [], $agency);

        $this->assertSame(['reserve', $agency, '12.5', (int) $w->id], array_slice($spy->calls[0], 0, 4));
        $this->assertSame($agency, (int) $w->agency_id);
        $this->assertSame((int) $user->id, (int) $w->user_id);
    }

    public function test_a_source_that_refuses_rolls_the_withdrawal_row_back(): void
    {
        $spy = $this->makeSpy('bd', new NotInfMoneyException('short'));
        WithdrawalSources::flush();
        WithdrawalSources::register($spy, 'qa');
        $before = DB::table('user_withdrawals')->count();
        $bd = $this->adminRow();

        try {
            WalletHelper::createWithdrawal(0, 25, $this->typeId(), [], null, $bd);
            $this->fail('the refusal must reach the caller');
        } catch (NotInfMoneyException $e) {
            $this->assertSame('short', $e->getMessage());
        }

        $this->assertSame($before, DB::table('user_withdrawals')->count(), 'no orphan pending row');
    }

    public function test_a_withdrawal_from_a_source_nobody_registered_is_refused_before_anything_is_written(): void
    {
        WithdrawalSources::flush();
        $before = DB::table('user_withdrawals')->count();

        foreach ([[null, 77], [5, null]] as [$agencyId, $bdId]) {
            try {
                WalletHelper::createWithdrawal(0, 25, $this->typeId(), [], $agencyId, $bdId);
                $this->fail('a source that is not installed must refuse');
            } catch (\LogicException $e) {
                $this->assertStringContainsString('not installed', $e->getMessage());
            }
        }

        $this->assertSame($before, DB::table('user_withdrawals')->count());
    }

    public function test_the_commission_goes_only_to_a_live_host_agency_exactly_as_agency_find_decided(): void
    {
        $host = $this->agencyRow(1);
        $ship = $this->agencyRow(2);
        $gone = $this->agencyRow(1);
        DB::table('agencies')->where('id', $gone)->update(['deleted_at' => now()]);

        $this->assertTrue(AgencyWalletHelper::isLiveHostAgency($host));
        $this->assertFalse(AgencyWalletHelper::isLiveHostAgency($ship), 'a shipping agency never gets a dollar wallet');
        $this->assertFalse(AgencyWalletHelper::isLiveHostAgency($gone), 'a soft-deleted agency is skipped, as Agency::find skipped it');
        $this->assertFalse(AgencyWalletHelper::isLiveHostAgency(999999999));
        foreach ([$host, $ship, $gone, 999999999] as $id) {
            $this->assertSame(\Modules\AgencyApp\Entities\Agency::find($id) !== null, AgencyWalletHelper::isLiveHostAgency($id), "agency {$id}");
        }

        $user = User::factory()->create();
        WalletHelper::addAllBalancesByDiffs($user->id, ['agency_target_earning' => 10], null, $host, 'm1', null, 'm1-op-' . Str::random(8));
        WalletHelper::addAllBalancesByDiffs($user->id, ['agency_target_earning' => 10], null, $ship, 'm1', null, 'm1-op-' . Str::random(8));
        WalletHelper::addAllBalancesByDiffs($user->id, ['agency_target_earning' => 10], null, $gone, 'm1', null, 'm1-op-' . Str::random(8));

        $this->assertSame(1, DB::table('agency_wallet_logs')->whereIn('agency_id', [$host, $ship, $gone])->count(), 'only the live host agency was credited');
        $this->assertSame($host, (int) DB::table('agency_wallet_logs')->whereIn('agency_id', [$host, $ship, $gone])->value('agency_id'));
    }

    // ---- coin_logs owners ----------------------------------------------

    private function agencyCoinLog(int $coins, int $startCoins = 100): array
    {
        $id = DB::table('agencies')->insertGetId(['name' => 'M1-SHIP-' . Str::random(6), 'type' => 2, 'coins' => $startCoins, 'is_frozen' => 0, 'app_owner_id' => null, 'created_at' => now(), 'updated_at' => now()]);
        $log = CoinLog::create([
            'obtained_coins' => $coins, 'user_id' => $id, 'user_type' => ShippingAgency::class,
            'method' => 'opay', 'status' => 0, 'trx' => 'm1-' . Str::random(12),
        ]);

        return [$id, $log];
    }

    public function test_a_shipping_agency_coin_log_credits_the_agency_once_through_the_registered_owner(): void
    {
        [$id, $log] = $this->agencyCoinLog(300);

        $owner = CoinHelper::applyCoinLog($log);
        $this->assertInstanceOf(ShippingAgency::class, $owner);
        $this->assertSame(400, (int) DB::table('agencies')->where('id', $id)->value('coins'));
        $this->assertSame(1, (int) $log->fresh()->status);

        $this->assertFalse(CoinHelper::applyCoinLog($log->fresh()), 'a replay credits nothing');
        $this->assertSame(400, (int) DB::table('agencies')->where('id', $id)->value('coins'));
    }

    public function test_an_owner_kind_nobody_registered_is_not_credited_and_the_claim_stays_open(): void
    {
        [$id, $log] = $this->agencyCoinLog(300);
        CoinLogOwners::flush();

        $this->assertFalse(CoinHelper::applyCoinLog($log));
        $this->assertSame(100, (int) DB::table('agencies')->where('id', $id)->value('coins'));
        $this->assertSame(0, (int) $log->fresh()->status, 'nothing was claimed: the row can still be paid when the feature is back');
    }

    public function test_an_owner_whose_credit_answers_false_claims_nothing(): void
    {
        [$id, $log] = $this->agencyCoinLog(300);
        CoinLogOwners::flush();
        CoinLogOwners::register(ShippingAgency::class, 'qa', fn () => false);

        $this->assertFalse(CoinHelper::applyCoinLog($log));
        $this->assertSame(0, (int) $log->fresh()->status);
    }

    public function test_a_registered_owner_class_credits_only_its_own_class_not_any_other_owner(): void
    {
        $called = 0;
        CoinLogOwners::flush();
        CoinLogOwners::register(ShippingAgency::class, 'qa', function ($owner) use (&$called) {
            $called++;

            return $owner;
        });
        // a coin_logs row owned by a HOST agency (another class) while only the shipping agency kind is registered
        $host = DB::table('agencies')->insertGetId(['name' => 'M1-HOSTOWN', 'type' => 1, 'coins' => 100, 'is_frozen' => 0, 'app_owner_id' => null, 'created_at' => now(), 'updated_at' => now()]);
        $log = CoinLog::create(['obtained_coins' => 300, 'user_id' => $host, 'user_type' => \Modules\AgencyApp\Entities\Agency::class, 'method' => 'opay', 'status' => 0, 'trx' => 'm1-decoy-' . Str::random(10)]);

        $this->assertFalse(CoinHelper::applyCoinLog($log));
        $this->assertSame(0, $called, 'the shipping agency credit must not run for an owner of another class');
        $this->assertSame(0, (int) $log->fresh()->status);
        $this->assertSame(100, (int) DB::table('agencies')->where('id', $host)->value('coins'));

        $this->assertNull(CoinLogOwners::creditFor(new User()));
        $this->assertNull(CoinLogOwners::creditFor(new \Modules\AgencyApp\Entities\Agency()));
        $this->assertNull(CoinLogOwners::creditFor(null));
        $this->assertNotNull(CoinLogOwners::creditFor(new ShippingAgency()));
    }

    public function test_a_concurrent_writer_between_the_read_and_the_credit_is_not_lost(): void
    {
        [$id, $log] = $this->agencyCoinLog(300, 100);
        $once = true;
        // the owner is read when the claim resolves `owner`; another request commits +50 right after that read
        ShippingAgency::retrieved(function () use (&$once, $id) {
            if ($once) {
                $once = false;
                DB::table('agencies')->where('id', $id)->increment('coins', 50);
            }
        });

        CoinHelper::applyCoinLog($log);

        $this->assertSame(450, (int) DB::table('agencies')->where('id', $id)->value('coins'), '100 + 50 (the concurrent writer) + 300, none lost');
    }

    public function test_an_owner_row_that_is_gone_by_the_time_of_the_lock_claims_nothing(): void
    {
        [$id, $log] = $this->agencyCoinLog(300, 100);
        $once = true;
        ShippingAgency::retrieved(function () use (&$once, $id) {
            if ($once) {
                $once = false;
                DB::table('agencies')->where('id', $id)->delete();
            }
        });

        $this->assertFalse(CoinHelper::applyCoinLog($log));
        $this->assertSame(0, (int) $log->fresh()->status, 'no credit and no claim for an agency that no longer exists');
    }

    public function test_a_second_owner_cannot_take_a_registered_coin_log_owner(): void
    {
        $this->expectException(\LogicException::class);
        CoinLogOwners::register(ShippingAgency::class, 'someone-else', fn () => false);
    }

    // ---- charge actors --------------------------------------------------

    public function test_charge_actors_reads_agencies_through_the_reader_the_agencies_feature_sets(): void
    {
        $id = DB::table('agencies')->insertGetId(['name' => 'M1-HOST', 'type' => 1, 'coins' => 0, 'is_frozen' => 0, 'app_owner_id' => null, 'created_at' => now(), 'updated_at' => now()]);

        $this->assertSame($id, (int) ChargeActors::agency($id)?->id);
        $this->assertNull(ChargeActors::agency(0));
    }
}
