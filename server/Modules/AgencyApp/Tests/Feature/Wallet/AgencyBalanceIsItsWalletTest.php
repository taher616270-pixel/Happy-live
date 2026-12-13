<?php

namespace Modules\AgencyApp\Tests\Feature\Wallet;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Modules\AgencyApp\Entities\Agency;
use Modules\AgencyApp\Transformers\Api\V1\AgencyResource;
use Modules\Wallet\Support\DollarPots;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * The balance an agency's owner sees on the agency's card (`salaryTransfer`, the app's `usd`, and `earning_transfer_balance_usd`) is
 * the agency's WALLET: what the wallet's own `agency` pot can pay now (DollarPots::available: balance - cut - held for withdrawals not
 * yet decided). It used to be the earnings hosts transferred to the agency (agency_earning_transfers, through a trait of the old
 * withdrawal system); owner 11-13: that system is removed and the transfer goes with it, no replacement.
 *
 * Every figure is a literal: the agency's wallet holds 60.00, 10.10 cut and 7.00 held -> 42.90; the old transfer row of the same agency
 * says 99.00 and another agency's wallet holds 500.00, and neither may show.
 *
 * The card reads the wallet WITHOUT a lock (AgencyWalletHelper::availableUsd, Adam's review): a locking read made the card wait while a
 * withdrawal or a charge held the row (3.7 s measured; with the default lock wait it ends in a 500). Every payment judges the dollars
 * again on the row it locks, so the card's answer decides nothing.
 */
class AgencyBalanceIsItsWalletTest extends TestCase
{
    use DatabaseTransactions;

    private const AGENCY = 977301;
    private const OTHER = 977302;
    private const LOCKED = 977303;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->fail('The agency card needs the real MySQL schema; got ' . DB::connection()->getDriverName());
        }

        Cache::flush();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
            \App\Http\Middleware\AppFeatureEnable::class,
        ]);

        $this->owner = User::factory()->create();
        $this->agency(self::AGENCY, $this->owner->id);
        $this->agency(self::OTHER, User::factory()->create()->id);
        $this->wallet(self::AGENCY, '60.00', '10.10', '7.00');
        $this->wallet(self::OTHER, '500.00', '0', '0');

        // the old reading's number: on a server that still has the old withdrawal system's table it must not reach the card
        if (Schema::hasTable('agency_earning_transfers')) {
            DB::table('agency_earning_transfers')->insert([
                'agency_id' => self::AGENCY, 'earning_usd' => 99.00, 'cut_amount' => 0, 'pending_usd' => 0, 'month' => 1, 'year' => 2026,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    private function agency(int $id, int $owner): void
    {
        Schema::disableForeignKeyConstraints();
        DB::table('agencies')->insert([
            'id' => $id, 'name' => 'QA-AGENCY-WALLET-' . $id, 'type' => 1, 'country_id' => 0, 'app_owner_id' => $owner, 'coins' => 0,
            'phone' => '6000' . $id, 'phone_code' => '+20', 'status' => 1, 'is_frozen' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        Schema::enableForeignKeyConstraints();
    }

    private function wallet(int $agencyId, string $balance, string $cut, string $pending): void
    {
        DB::table('agency_wallets')->insert([
            'agency_id' => $agencyId, 'balance' => $balance, 'cut_amount' => $cut, 'pending_amount' => $pending, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function card(User $as, int $agencyId = self::AGENCY): array
    {
        $request = Request::create('/api/x', 'GET');
        Sanctum::actingAs($as);
        $request->setUserResolver(fn () => $as);

        return json_decode(json_encode((new AgencyResource(Agency::withoutGlobalScopes()->findOrFail($agencyId)))->resolve($request)), true);
    }

    public function test_the_owner_sees_what_the_agency_wallet_can_pay_now(): void
    {
        $data = $this->card($this->owner);

        $this->assertSame('42.90', DollarPots::available('agency', self::AGENCY), 'the wallet itself: 60.00 - 10.10 cut - 7.00 held');
        $this->assertSame(42, $data['salaryTransfer'], 'floor(42.90), an int: the published app parses it with int.tryParse');
        $this->assertEqualsWithDelta(42.9, $data['earning_transfer_balance_usd'], 0.0001, "the wallet's 42.90, not the old transfer row's 99 nor the other agency's 500");
    }

    public function test_a_withdrawal_decided_moves_the_balance_on_the_card(): void
    {
        // the 7.00 held is released (a refused withdrawal): the card follows the wallet
        DB::table('agency_wallets')->where('agency_id', self::AGENCY)->update(['pending_amount' => 0]);

        $data = $this->card($this->owner);

        $this->assertSame(49, $data['salaryTransfer']);
        $this->assertEqualsWithDelta(49.9, $data['earning_transfer_balance_usd'], 0.0001, '60.00 - 10.10');
    }

    public function test_an_agency_without_a_wallet_row_shows_zero_under_both_names(): void
    {
        DB::table('agency_wallets')->where('agency_id', self::AGENCY)->delete();

        $data = $this->card($this->owner);

        $this->assertSame(0, $data['salaryTransfer']);
        $this->assertEquals(0, $data['earning_transfer_balance_usd']);
    }

    public function test_a_wallet_driven_below_zero_shows_zero_never_a_negative_balance(): void
    {
        // an old write took the wallet under zero: 5.00 - 10.10 cut - 7.00 held
        DB::table('agency_wallets')->where('agency_id', self::AGENCY)->update(['balance' => '5.00']);

        $data = $this->card($this->owner);

        $this->assertSame(0, $data['salaryTransfer']);
        $this->assertEquals(0, $data['earning_transfer_balance_usd'], 'never -12.10');
        $this->assertSame('0.00', \Modules\Withdrawal\Support\WithdrawerKinds::require('host_agency')->available(self::AGENCY), 'the withdrawal kind reads the same answer');
    }

    public function test_a_visitor_never_sees_the_balance(): void
    {
        $data = $this->card(User::factory()->create());

        $this->assertArrayNotHasKey('salaryTransfer', $data);
        $this->assertArrayNotHasKey('earning_transfer_balance_usd', $data);
        $this->assertArrayNotHasKey('dollar', $data);
    }

    public function test_the_card_of_the_real_route_carries_the_wallet(): void
    {
        // update-info answers with the card; a host agency's id reaches this feature's card (HostAgencies::card)
        Sanctum::actingAs($this->owner);
        $data = $this->postJson('api/agencies/update-info', ['agency_id' => self::AGENCY])->assertOk()->json('data');

        $this->assertSame(self::AGENCY, $data['id']);
        $this->assertSame(42, $data['salaryTransfer']);
        $this->assertEqualsWithDelta(42.9, $data['earning_transfer_balance_usd'], 0.0001);
    }

    public function test_the_card_reads_the_wallet_without_a_lock(): void
    {
        $locking = [];
        DB::listen(function ($query) use (&$locking): void {
            $sql = strtolower($query->sql);
            if (str_contains($sql, 'agency_wallets') && (str_contains($sql, 'for update') || str_contains($sql, 'lock in share mode') || str_contains($sql, 'for share'))) {
                $locking[] = $query->sql;
            }
        });

        $card = $this->card($this->owner);
        Sanctum::actingAs($this->owner);
        $route = $this->postJson('api/agencies/update-info', ['agency_id' => self::AGENCY])->assertOk()->json('data');

        $this->assertSame(42, $card['salaryTransfer'], 'the card did read the wallet');
        $this->assertSame(42, $route['salaryTransfer']);
        $this->assertSame([], $locking, 'a card is a screen: it never locks the wallet row');
    }

    /**
     * A second connection holds a lock on the agency's wallet row (an uncommitted row it wrote, as a payment's transaction does) for 3 s;
     * this connection gives up a lock wait after 1 s. A locking read of the card ends in "Lock wait timeout exceeded"; a plain read answers
     * at once (the uncommitted row is not visible to it, so 0). Nothing is committed: the holder rolls back.
     */
    public function test_the_card_does_not_wait_on_a_payment_holding_the_wallet_row(): void
    {
        $conn = config('database.connections.' . config('database.default'));
        $dsn = isset($conn['unix_socket']) && $conn['unix_socket'] !== ''
            ? 'mysql:unix_socket=' . $conn['unix_socket'] . ';dbname=' . $conn['database']
            : 'mysql:host=' . $conn['host'] . ';port=' . ($conn['port'] ?? 3306) . ';dbname=' . $conn['database'];
        $holder = '$p = new PDO(getenv("HOLD_DSN"), getenv("HOLD_USER"), getenv("HOLD_PASS"), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);'
            . '$p->exec("SET SESSION foreign_key_checks = 0"); $p->beginTransaction();'
            . '$p->exec("INSERT INTO agency_wallets (agency_id, balance, cut_amount, pending_amount, created_at, updated_at) VALUES (' . self::LOCKED . ', 80, 0, 0, NOW(), NOW())");'
            . 'echo "held"; fflush(STDOUT); sleep(3); $p->rollBack();';
        // the credentials ride in the environment of the child, never on its command line
        $process = new Process([PHP_BINARY, '-r', $holder], base_path(), ['HOLD_DSN' => $dsn, 'HOLD_USER' => (string) $conn['username'], 'HOLD_PASS' => (string) $conn['password']], null, 30);
        $process->start();
        $process->waitUntil(fn (string $type, string $out): bool => str_contains($out, 'held'));

        $timeout = DB::selectOne('SELECT @@SESSION.innodb_lock_wait_timeout AS t')->t;
        DB::statement('SET SESSION innodb_lock_wait_timeout = 1');
        $owner = User::factory()->create();
        $agency = (new Agency())->forceFill(['id' => self::LOCKED, 'app_owner_id' => $owner->id]);
        $request = Request::create('/api/x', 'GET');
        Sanctum::actingAs($owner);
        $request->setUserResolver(fn () => $owner);

        $started = microtime(true);
        try {
            $data = json_decode(json_encode((new AgencyResource($agency))->resolve($request)), true);
        } finally {
            $waited = microtime(true) - $started;
            DB::statement('SET SESSION innodb_lock_wait_timeout = ' . (int) $timeout);
            $process->wait();
        }

        $this->assertTrue($process->isSuccessful(), 'the holder held the row: ' . $process->getErrorOutput());
        $this->assertLessThan(0.9, $waited, 'the card answered without waiting on the held row');
        $this->assertSame(0, $data['salaryTransfer'], 'the row of the payment is not committed: nothing to show yet');
    }

    /**
     * The agency model and its card load where the old withdrawal system's classes are gone (its module is removed next): a child process
     * whose first autoloader refuses every Modules\SalaryWithdrawal class loads both.
     */
    public function test_the_agency_model_and_card_load_without_the_old_withdrawal_module(): void
    {
        $code = '$l = require ' . var_export(base_path('vendor/autoload.php'), true) . ';'
            . 'spl_autoload_register(function ($c) { if (str_starts_with($c, "Modules\\\\SalaryWithdrawal\\\\")) { throw new RuntimeException("refused " . $c); } }, true, true);'
            . 'class_exists(' . var_export(Agency::class, true) . ') && class_exists(' . var_export(AgencyResource::class, true) . ') && print "loaded";';

        $process = new Process([PHP_BINARY, '-r', $code], base_path());
        $process->run();

        $this->assertSame('loaded', trim($process->getOutput()), 'the agency model needs nothing of the old withdrawal module: ' . $process->getErrorOutput() . $process->getOutput());
    }
}
