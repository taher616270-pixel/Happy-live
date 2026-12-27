<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Tests\Feature\Roles;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Omar 11-15 (P3 of the roles card): the panel's "change agency" reads the user's row under its lock (ChangeAgencyAction::handle,
 * lockForUpdate) and had no race test. What the lock decides: the agency he LEAVES, the one whose gift rows and join row the action
 * closes. A move that commits while the panel's move waits (here the membership's own move to another agency) must be seen: the panel
 * closes the rows of the agency he is in when it gets the row, not of the one a plain read saw before. Two real processes, met where it
 * matters (the first holds the user's row until the second waits for it, seen by the database).
 *
 * A committing class: the fixtures are committed for the other process; tearDown takes them back.
 */
final class ChangeAgencyActionRaceTest extends TestCase
{
    use ProvisionsAdminRbac;

    private const WORKER = 'Modules/AgencyApp/Tests/Support/host_transfer_race_worker.php';

    /** @var list<int> */
    private array $users = [];

    /** @var list<int> */
    private array $agencies = [];

    private int $admin = 0;

    protected function setUp(): void
    {
        parent::setUp();
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        Cache::flush();
        Cache::put('host_agency', 1);
        $this->admin = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-move-race-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA MOVE RACE', 'type' => 'employee', 'country_id' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insertOrIgnore(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $this->admin, 'created_at' => now(), 'updated_at' => now()]);
    }

    protected function tearDown(): void
    {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        DB::table('gift_logs')->whereIn('receiver_id', $this->users)->delete();
        DB::table('users_joined_agencies')->whereIn('user_id', $this->users)->delete();
        foreach (['user_target_earnings' => 'user_id', 'monthly_diamond_receives' => 'user_id', 'agency_user_jobs' => 'user_id'] as $table => $column) {
            if (Schema::hasTable($table)) {
                DB::table($table)->whereIn($column, $this->users)->delete();
            }
        }
        DB::table('users')->whereIn('id', $this->users)->delete();
        Schema::disableForeignKeyConstraints();
        DB::table('agencies')->whereIn('id', $this->agencies)->delete();
        Schema::enableForeignKeyConstraints();
        DB::table('admin_role_users')->where('user_id', $this->admin)->delete();
        DB::table('admin_users')->where('id', $this->admin)->delete();
        Cache::flush();
        parent::tearDown();
    }

    /** a live host agency with its owner a host in it (committed) */
    private function agency(): int
    {
        $owner = (int) User::factory()->create(['agency_id' => 0, 'type_user' => 0])->id;
        $this->users[] = $owner;
        Schema::disableForeignKeyConstraints();
        $id = (int) DB::table('agencies')->insertGetId([
            'name' => 'QA-MOVE-RACE-' . uniqid(), 'type' => 1, 'country_id' => 0, 'app_owner_id' => $owner, 'coins' => 0,
            'phone' => (string) random_int(10000000, 99999999), 'phone_code' => '+20', 'status' => 1, 'is_frozen' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        Schema::enableForeignKeyConstraints();
        DB::table('users')->where('id', $owner)->update(['agency_id' => $id, 'is_host' => 1, 'type_user' => 2]);
        $this->agencies[] = $id;

        return $id;
    }

    private function giftRow(int $receiver, int $agency): int
    {
        return (int) DB::table('gift_logs')->insertGetId([
            'giftId' => 0, 'giftName' => 'QA gift', 'roomowner_id' => 0, 'giftPrice' => 1, 'giftNum' => 1, 'sender_id' => 0, 'receiver_id' => $receiver,
            'receiver_obtain' => 0, 'agency_id' => $agency, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function race(array $first, array $second): array
    {
        $round = \Tests\Support\TwoProcessRace::run(base_path(self::WORKER), $first, $second, 1, ['ready' => true, 'timeout' => 90])[0];

        return [trim((string) $round['a']['out']) ?: trim((string) $round['a']['stderr']), trim((string) $round['b']['out']) ?: trim((string) $round['b']['stderr'])];
    }

    public function test_a_move_committed_while_the_panel_waits_is_the_agency_the_panel_closes(): void
    {
        $from = $this->agency();
        $meanwhile = $this->agency();
        $to = $this->agency();
        $host = (int) User::factory()->create(['agency_id' => 0, 'type_user' => 0])->id;
        $this->users[] = $host;
        DB::table('users')->where('id', $host)->update(['agency_id' => $from, 'is_host' => 1, 'type_user' => 1]);
        $ofFrom = $this->giftRow($host, $from);
        $ofMeanwhile = $this->giftRow($host, $meanwhile);

        [$move, $panel] = $this->race(
            ['move', (string) $host, (string) $meanwhile, '--hold-at=users', '--held={barrier}.held', '--me={barrier}.a', '--other={barrier}.b'],
            ['panel-move', (string) $host, (string) $to, (string) $this->admin, '--start={barrier}.held', '--me={barrier}.b'],
        );

        $this->assertSame('DONE', $move, 'the membership moved him first');
        $this->assertSame('DONE', $panel, 'then the panel moved him');
        $this->assertSame($to, (int) DB::table('users')->where('id', $host)->value('agency_id'));
        $finished = fn (int $id) => (int) DB::table('gift_logs')->where('id', $id)->value('is_finished');
        $this->assertSame(1, $finished($ofMeanwhile), 'the panel closed the rows of the agency he was in when it got his row');
        $this->assertSame(0, $finished($ofFrom), 'not the rows of the agency a read before the wait saw');
        $this->assertNotNull(
            DB::table('users_joined_agencies')->where(['user_id' => $host, 'agency_id' => $meanwhile])->whereNotNull('leave_date')->value('id'),
            'his join row of the agency he left has its leave date',
        );
    }
}
