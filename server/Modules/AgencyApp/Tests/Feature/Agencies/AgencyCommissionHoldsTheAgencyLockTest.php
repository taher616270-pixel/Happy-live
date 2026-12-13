<?php

namespace Modules\AgencyApp\Tests\Feature\Agencies;

use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Youssef's Q1 (11-13): a commission credit holds the agency's row from its check to its write, so a deletion (which locks the agency first,
 * then its wallet) waits for it and finds the credit in the wallet, or runs first and the credit finds the agency deleted. Measured with a
 * second connection on committed rows: while the credit holds the row, the deletion's write waits and times out. A committing class: its rows
 * are taken back when it ends.
 */
class AgencyCommissionHoldsTheAgencyLockTest extends TestCase
{
    private int $agency;

    protected function setUp(): void
    {
        parent::setUp();
        $owner = User::factory()->create();
        Schema::disableForeignKeyConstraints();
        $this->agency = (int) DB::table('agencies')->insertGetId([
            'name' => 'QA-LOCK-' . uniqid(), 'type' => 1, 'country_id' => 0, 'app_owner_id' => $owner->id, 'coins' => 0,
            'phone' => (string) random_int(10000000, 99999999), 'phone_code' => '+20', 'status' => 1, 'is_frozen' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        Schema::enableForeignKeyConstraints();
    }

    private function secondConnection(): \PDO
    {
        $c = config('database.connections.mysql');
        $pdo = new \PDO('mysql:host=' . $c['host'] . ';port=' . $c['port'] . ';dbname=' . $c['database'], $c['username'], $c['password'], [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('SET SESSION innodb_lock_wait_timeout = 1');

        return $pdo;
    }

    public function test_the_deletion_waits_while_a_credit_holds_the_agency(): void
    {
        $other = $this->secondConnection();
        $waited = null;
        $credited = false;
        DB::listen(function ($query) use ($other, &$waited, &$credited) {
            if ($waited !== null || ! str_contains($query->sql, 'insert into `agency_wallet_logs`')) {
                return;
            }
            // the credit is about to commit: the deletion's write on the agency row, from another connection, must wait for it
            try {
                $other->prepare('UPDATE `agencies` SET `deleted_at` = NOW() WHERE `id` = ?')->execute([$this->agency]);
                $waited = false;
            } catch (\PDOException $e) {
                $waited = str_contains($e->getMessage(), 'Lock wait timeout');
            }
            $credited = true;
        });

        FeatureCalls::call('agency.credit_commission', null, $this->agency, '5.0000', 'agency_owner', null, 'op-lock-1', null);

        $this->assertTrue($credited, 'the credit wrote its log line');
        $this->assertTrue($waited, 'the deletion\'s write waited for the credit');
        $this->assertNull(DB::table('agencies')->where('id', $this->agency)->value('deleted_at'));
        $this->assertEquals(5, (float) DB::table('agency_wallets')->where('agency_id', $this->agency)->value('balance'));
    }
}
