<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Tests\Feature\Agencies;

use App\Models\User;
use App\Support\Account\AccountForfeitRefused;
use App\Support\Account\AccountForfeiters;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The agency's settler counts its members as they are now (a locking read), not from the caller's snapshot (the coordinator 11-14, after the BD's
 * settler: a REPEATABLE READ transaction reads what was there at its first read). Run on its own, the settler of an agency a member joined after that
 * first read refuses, and gives up nothing. The member joins from a second connection and commits; tearDown takes him back.
 */
final class AgencySettlerCountsMembersNowTest extends TestCase
{
    use DatabaseTransactions;

    private ?\Illuminate\Database\Connection $other = null;

    private int $joined = 0;

    protected function tearDown(): void
    {
        // this test's transaction first: the settler's locking read holds the member's row, and the other connection's delete would wait for it
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        if ($this->other !== null) {
            if ($this->joined > 0) {
                $this->other->table('users')->where('id', $this->joined)->delete();
            }
            $this->other->disconnect();
        }
        parent::tearDown();
    }

    /**
     * A user deleted (soft) who still names the agency is no member (AgencyMembersMove::count reads live users): the locking read takes his row
     * as well, and the count leaves him out, so the agency is settled (Mariam's R3c: counting him refused it).
     */
    public function test_a_soft_deleted_user_of_the_agency_is_no_member_and_the_agency_is_settled(): void
    {
        $owner = User::factory()->create(['agency_id' => 0]);
        Schema::disableForeignKeyConstraints();
        $agency = (int) DB::table('agencies')->insertGetId([
            'name' => 'QA-SETTLER-GONE-' . uniqid(), 'type' => 1, 'country_id' => 0, 'app_owner_id' => $owner->id, 'coins' => 300,
            'phone' => (string) random_int(10000000, 99999999), 'phone_code' => '+20', 'status' => 1, 'is_frozen' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        Schema::enableForeignKeyConstraints();
        DB::table('users')->where('id', $owner->id)->update(['agency_id' => $agency]);
        $gone = User::factory()->create(['agency_id' => $agency, 'type_user' => 1, 'is_host' => 1]);
        DB::table('users')->where('id', $gone->id)->update(['deleted_at' => now()]);

        $done = app(AccountForfeiters::class)->run('agency', $agency);

        $this->assertContains('agency_coins', array_column($done, 'kind'), 'the agency was not settled');
        $this->assertSame(0, (int) DB::table('agencies')->where('id', $agency)->value('coins'));
    }

    public function test_a_member_who_joined_after_the_callers_first_read_refuses_the_settling(): void
    {
        $owner = User::factory()->create(['agency_id' => 0]);
        Schema::disableForeignKeyConstraints();
        $agency = (int) DB::table('agencies')->insertGetId([
            'name' => 'QA-SETTLER-NOW-' . uniqid(), 'type' => 1, 'country_id' => 0, 'app_owner_id' => $owner->id, 'coins' => 300,
            'phone' => (string) random_int(10000000, 99999999), 'phone_code' => '+20', 'status' => 1, 'is_frozen' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        Schema::enableForeignKeyConstraints();
        DB::table('users')->where('id', $owner->id)->update(['agency_id' => $agency]);

        // this transaction's snapshot is taken here (a consistent read of users)
        $this->assertSame(0, DB::table('users')->where('agency_id', $agency)->where('id', '!=', $owner->id)->count());

        // a host joins the agency from another connection, committed
        config(['database.connections.qa_other' => config('database.connections.mysql')]);
        $this->other = DB::connection('qa_other');
        $host = User::factory()->make(['agency_id' => $agency, 'type_user' => 1, 'is_host' => 1])->getAttributes();
        $this->joined = (int) $this->other->table('users')->insertGetId($host);
        $this->assertSame(0, DB::table('users')->where('agency_id', $agency)->where('id', '!=', $owner->id)->count(), 'the snapshot does not see him');

        try {
            // through the base's port, as a deletion runs it: the wallet takes the agency's coins inside it, so a settler that let the member through gives them up
            app(AccountForfeiters::class)->run('agency', $agency);
            $this->fail('the agency was settled while a member is in it');
        } catch (AccountForfeitRefused $refused) {
            $this->assertSame(__('agencyapp::dashboard.delete_agency_needs_a_target', ['count' => 1]), $refused->getMessage());
        }
        $this->assertSame(300, (int) DB::table('agencies')->where('id', $agency)->value('coins'), 'nothing was given up');
    }
}
