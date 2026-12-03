<?php

namespace Modules\Wallet\Tests\Feature;

use Modules\Wallet\Helpers\CoinHelper;
use Modules\Wallet\Entities\CoinLog;
use Modules\PaymentGateways\Entities\ShippingAgency;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\TwoProcessRace;
use Tests\TestCase;

/**
 * #1293: a shipping agency that bought coins (a claimed coin_logs row) is credited by the money engine through the agencies feature's
 * CoinLogOwners closure, inside CoinHelper::applyCoinLog's transaction (coin_logs locked first, then the agencies row). Pinned with real rows:
 *   - two REAL processes claiming the same coin_log credit once and answer false once;
 *   - a log that says "shipping agency" behind a HOST agency's id (the decoy), and a soft-deleted agency, answer false and the log stays open;
 *   - a fraction of a coin is refused by the closure and changes nothing.
 * No DatabaseTransactions: the race needs committed rows, so every test removes what it created.
 */
class ShippingAgencyCoinClaimTest extends TestCase
{
    use \Modules\Wallet\Tests\Support\NeedsOtherFeatures;

    private array $agencyIds = [];
    private array $logIds = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->needs(['agencies', 'coin_logs']);
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs MySQL row locks');
        }
        // the claim reads the registered owner: register it explicitly, whatever a neighbour test flushed
        \Modules\Wallet\Support\CoinLogOwners::flush();
        \Modules\AgencyApp\Services\Agencies\AgencyWalletSeams::register();
    }

    protected function tearDown(): void
    {
        if ($this->logIds) {
            DB::table('coin_logs')->whereIn('id', $this->logIds)->delete();
        }
        if ($this->agencyIds) {
            DB::table('agencies')->whereIn('id', $this->agencyIds)->delete();
        }
        parent::tearDown();
    }

    private function agency(int $type, int $coins = 100, bool $deleted = false): int
    {
        $id = DB::table('agencies')->insertGetId([
            'name' => 'CA-' . Str::random(6), 'type' => $type, 'coins' => $coins, 'is_frozen' => 0, 'app_owner_id' => null,
            'deleted_at' => $deleted ? now() : null, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $this->agencyIds[] = $id;
    }

    private function log(int $agencyId, int $coins): CoinLog
    {
        $log = CoinLog::create(['obtained_coins' => $coins, 'user_id' => $agencyId, 'user_type' => ShippingAgency::class, 'method' => 'opay', 'status' => 0, 'trx' => 'ca-' . Str::random(12)]);
        $this->logIds[] = $log->id;

        return $log;
    }

    private function coins(int $id): int
    {
        return (int) DB::table('agencies')->where('id', $id)->value('coins');
    }

    public function test_two_real_processes_claiming_the_same_log_credit_once(): void
    {
        $worker = base_path('Modules/Wallet/Tests/Support/shipping_agency_credit_race_worker.php');

        for ($round = 0; $round < 3; $round++) {
            $agency = $this->agency(2, 100);
            $log = $this->log($agency, 300);
            $args = [$log->id];

            $r = TwoProcessRace::run($worker, $args, $args, 1, ['ready' => true])[0];
            $out = [trim($r['a']['out']), trim($r['b']['out'])];
            $msg = 'round ' . $round . ': ' . json_encode([$out, $r['a']['stderr'] ?? '', $r['b']['stderr'] ?? '']);

            $this->assertSame(1, count(array_filter($out, fn ($o) => $o === 'CREDITED')), $msg);
            $this->assertSame(1, count(array_filter($out, fn ($o) => $o === 'FALSE')), $msg);
            $this->assertSame(400, $this->coins($agency), 'credited twice or not at all. ' . $msg);
            $this->assertSame(1, (int) CoinLog::query()->whereKey($log->id)->value('status'), $msg);
        }
    }

    public function test_a_host_agency_behind_the_same_kind_of_log_is_never_credited(): void
    {
        $host = $this->agency(1, 100);
        $log = $this->log($host, 300);   // the log says "shipping agency", the id is a HOST agency (the decoy)

        $this->assertFalse(CoinHelper::applyCoinLog($log));
        $this->assertSame(100, $this->coins($host));
        $this->assertSame(0, (int) $log->fresh()->status, 'the log must stay open');
    }

    public function test_a_soft_deleted_shipping_agency_answers_false_and_the_log_stays_open(): void
    {
        $gone = $this->agency(2, 100, deleted: true);
        $log = $this->log($gone, 300);

        $this->assertFalse(CoinHelper::applyCoinLog($log));
        $this->assertSame(100, $this->coins($gone));
        $this->assertSame(0, (int) $log->fresh()->status);
    }

    public function test_a_fraction_of_a_coin_is_refused_by_the_registered_owner_and_the_log_stays_open(): void
    {
        $agency = $this->agency(2, 100);
        $log = $this->log($agency, 300);
        $owner = ShippingAgency::query()->findOrFail($agency);

        $fractional = new CoinLog(['obtained_coins' => 1.5]);   // in memory only: the column is an unsigned BIGINT and cannot hold one
        $credit = \Modules\Wallet\Support\CoinLogOwners::creditFor($owner);
        $this->assertNotNull($credit);

        try {
            DB::transaction(fn () => $credit($owner, $fractional));
            $this->fail('1.5 coins must be refused');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('whole number', $e->getMessage());
        }
        $this->assertSame(100, $this->coins($agency));
        $this->assertSame(0, (int) $log->fresh()->status);
    }

    public function test_a_normal_purchase_credits_once_and_replay_credits_nothing(): void
    {
        $agency = $this->agency(2, 100);
        $log = $this->log($agency, 300);

        $this->assertInstanceOf(ShippingAgency::class, CoinHelper::applyCoinLog($log));
        $this->assertSame(400, $this->coins($agency));
        $this->assertSame(1, (int) $log->fresh()->status);

        $this->assertFalse(CoinHelper::applyCoinLog($log->fresh()));
        $this->assertSame(400, $this->coins($agency));
    }
    public function test_a_grant_with_nothing_bought_and_nothing_paid_is_claimed_without_crediting_like_a_user_log(): void
    {
        $agency = $this->agency(2, 100);

        foreach ([[0, 0], [0, null], [null, 0], [null, null]] as [$coins, $paid]) {
            $log = $this->log($agency, 300);
            DB::table('coin_logs')->where('id', $log->id)->update(['obtained_coins' => $coins, 'paid_usd' => $paid]);

            $this->assertInstanceOf(ShippingAgency::class, CoinHelper::applyCoinLog($log->fresh()));
            $this->assertSame(1, (int) $log->fresh()->status, 'a zero grant is claimed, not left open');
            $this->assertSame(100, $this->coins($agency), 'and credits nothing');
        }
    }

    public function test_a_paid_log_with_no_coins_stays_open_and_says_so_loudly(): void
    {
        $agency = $this->agency(2, 100);
        \Illuminate\Support\Facades\Log::spy();

        foreach ([0, null] as $coins) {
            $log = $this->log($agency, 300);
            DB::table('coin_logs')->where('id', $log->id)->update(['obtained_coins' => $coins, 'paid_usd' => 12.5]);

            $this->assertFalse(CoinHelper::applyCoinLog($log->fresh()));
            $this->assertSame(0, (int) $log->fresh()->status, 'money was paid: the log must not be closed');
        }
        $this->assertSame(100, $this->coins($agency));
        \Illuminate\Support\Facades\Log::shouldHaveReceived('critical')->twice();
    }

    public function test_a_stale_agency_that_was_deleted_after_it_was_loaded_answers_false(): void
    {
        $agency = $this->agency(2, 100);
        $log = $this->log($agency, 300);
        $stale = ShippingAgency::query()->findOrFail($agency);
        DB::table('agencies')->where('id', $agency)->delete();   // hard delete after the model was loaded: the locked read finds nothing

        $credit = \Modules\Wallet\Support\CoinLogOwners::creditFor($stale);
        $this->assertNotNull($credit);

        $result = DB::transaction(fn () => $credit($stale, $log));

        $this->assertFalse($result, 'a vanished agency is "nothing to credit", not an exception');
        $this->assertSame(0, (int) $log->fresh()->status);
    }
    public function test_a_negative_figure_is_refused_by_the_registered_owner_and_the_log_stays_open(): void
    {
        $agency = $this->agency(2, 100);
        $log = $this->log($agency, 300);
        $owner = ShippingAgency::query()->findOrFail($agency);
        $credit = \Modules\Wallet\Support\CoinLogOwners::creditFor($owner);

        try {
            DB::transaction(fn () => $credit($owner, new CoinLog(['obtained_coins' => -5])));
            $this->fail('a negative purchase must be refused');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('whole number', $e->getMessage());
        }
        $this->assertSame(100, $this->coins($agency));
        $this->assertSame(0, (int) $log->fresh()->status);
    }

    public function test_a_credit_past_the_ceiling_is_refused_loudly_and_the_log_stays_open(): void
    {
        $agency = $this->agency(2, 100);
        DB::table('agencies')->where('id', $agency)->update(['coins' => \Modules\PaymentGateways\Services\ShippingAgencyCoinsEngine::MAX_COINS - 5]);
        $log = $this->log($agency, 10);

        try {
            CoinHelper::applyCoinLog($log);
            $this->fail('an overflowing purchase must throw, never be dropped or half applied');
        } catch (\RuntimeException) {
        }
        $this->assertSame(\Modules\PaymentGateways\Services\ShippingAgencyCoinsEngine::MAX_COINS - 5, $this->coins($agency));
        $this->assertSame(0, (int) $log->fresh()->status, 'the claim rolled back: the log is open and the webhook can be retried');
    }
}