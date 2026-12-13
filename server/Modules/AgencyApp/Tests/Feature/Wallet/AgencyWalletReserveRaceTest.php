<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Tests\Feature\Wallet;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\TwoProcessRace;
use Tests\TestCase;

/**
 * Two REAL processes hold 60 dollars each on one agency wallet that holds 100 (AgencyWalletHelper::reserve, ManagesLedgerWallet::ledgerReserve,
 * the hold a withdrawal request places). The first stops right after its read of the wallet row inside its transaction until the second is
 * holding too (agency_wallet_reserve_race_worker.php): the row lock of that read is what makes the second wait and then see the first hold.
 * Exactly one hold stands, the other is refused, and the wallet holds 60, never 120 (Adam: taking lockForUpdate off the read went unseen).
 * Committed rows (the processes are other connections): the test removes its own agency, wallet and log rows.
 */
class AgencyWalletReserveRaceTest extends TestCase
{
    private const WORKER = 'Modules/AgencyApp/Tests/Support/agency_wallet_reserve_race_worker.php';

    private int $agencyId;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs real row locks (MySQL/MariaDB).');
        }
        Schema::disableForeignKeyConstraints();
        $this->agencyId = (int) DB::table('agencies')->insertGetId([
            'name' => 'QA-RESERVE-RACE-' . uniqid(), 'type' => 1, 'country_id' => 0, 'app_owner_id' => null, 'coins' => 0,
            'phone' => (string) random_int(10000000, 99999999), 'phone_code' => '+20', 'status' => 1, 'is_frozen' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        Schema::enableForeignKeyConstraints();
        DB::table('agency_wallets')->insert(['agency_id' => $this->agencyId, 'balance' => 100, 'cut_amount' => 0, 'pending_amount' => 0, 'created_at' => now(), 'updated_at' => now()]);
    }

    protected function tearDown(): void
    {
        DB::table('agency_wallet_logs')->where('agency_id', $this->agencyId)->delete();
        DB::table('agency_wallets')->where('agency_id', $this->agencyId)->delete();
        DB::table('agencies')->where('id', $this->agencyId)->delete();
        parent::tearDown();
    }

    public function test_two_holds_of_sixty_on_a_hundred_one_stands_and_the_wallet_never_holds_more_than_it_has(): void
    {
        for ($round = 0; $round < 2; $round++) {
            DB::table('agency_wallets')->where('agency_id', $this->agencyId)->update(['pending_amount' => 0]);

            $race = TwoProcessRace::run(base_path(self::WORKER), ['first', (string) $this->agencyId, '60'], ['second', (string) $this->agencyId, '60'], 1, ['ready' => true, 'timeout' => 60])[0];
            $answers = [trim((string) $race['a']['out']), trim((string) $race['b']['out'])];

            $this->assertSame('DONE', $answers[0], "round {$round}: the first hold stands: " . json_encode($race));
            // the wallet's name of the exception is an alias of the base's class since wallet 1.22.54 (11-14): a thrown one reports the base name
            $this->assertStringStartsWith('EXC ' . \App\Exceptions\NotInfMoneyException::class, $answers[1], "round {$round}: the second waited for the first and saw its hold: " . json_encode($answers));
            $this->assertEquals(60, (float) DB::table('agency_wallets')->where('agency_id', $this->agencyId)->value('pending_amount'), "round {$round}: one hold of 60, never two");
            $this->assertSame(1, DB::table('agency_wallet_logs')->where('agency_id', $this->agencyId)->where('operation', 'withdrawal_pending')->count() - $round, "round {$round}: one hold in the log");
        }
    }
}
