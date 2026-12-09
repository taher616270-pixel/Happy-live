<?php

namespace Modules\AgencyApp\Tests\Feature\Agencies;

use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AgencyApp\Services\Agencies\AgencyDeletion;
use Modules\AgencyApp\Services\Agencies\AgencyDeletionRefused;
use Tests\TestCase;

/**
 * Adam 11-13: once the agency is held, the deletion reads its people again under a lock, WITHOUT waiting (FOR UPDATE NOWAIT): a member's row
 * locked elsewhere (someone joining right now) is a change, never waited for while the agency is held, and never taken as "the same people".
 * Any other error of the database is no change of its people and reaches the caller as it is. The users are locked in id order through
 * their primary key.
 *
 * A committing class: a second connection holds a row, so the fixtures have to be committed; tearDown takes them back.
 */
final class AgencyDeletionReadsItsPeopleWithoutWaitingTest extends TestCase
{
    /** the deletion's own lock wait: a lock it waited for would take this long, twice (it starts over once) */
    private const WAIT_S = 4;

    /** @var list<int> */
    private array $users = [];

    /** @var list<int> */
    private array $agencies = [];

    private ?\Illuminate\Database\Connection $other = null;

    private int $agency = 0;

    private int $target = 0;

    private int $newcomer = 0;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['agencies', 'users', 'users_joined_agencies', 'agency_wallets'] as $table) {
            if (! Schema::hasTable($table)) {
                $this->markTestSkipped("required table `{$table}` missing in the test DB.");
            }
        }
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        Cache::flush();
        $owner = $this->user(['agency_id' => 0]);
        $this->agency = $this->agencyRow($owner);
        $this->target = $this->agencyRow($this->user(['agency_id' => 0]));
        DB::table('users')->where('id', $owner)->update(['agency_id' => $this->agency]);
        $this->user(['agency_id' => $this->agency, 'type_user' => 1, 'is_host' => 1]);
        $this->newcomer = $this->user(['agency_id' => 0, 'type_user' => 1, 'is_host' => 1]);
    }

    protected function tearDown(): void
    {
        if ($this->other !== null) {
            while ($this->other->transactionLevel() > 0) {
                $this->other->rollBack();
            }
            $this->other->disconnect();
        }
        DB::statement('SET SESSION innodb_lock_wait_timeout = 50');
        foreach ($this->users as $id) {
            DB::table('users_joined_agencies')->where('user_id', $id)->delete();
            DB::table('users')->where('id', $id)->delete();
        }
        foreach ($this->agencies as $id) {
            DB::table('agency_wallets')->where('agency_id', $id)->delete();
            DB::table('agencies')->where('id', $id)->delete();
        }
        parent::tearDown();
    }

    private function user(array $attributes): int
    {
        $id = (int) User::factory()->create($attributes)->id;
        $this->users[] = $id;

        return $id;
    }

    private function agencyRow(int $owner): int
    {
        Schema::disableForeignKeyConstraints();
        $id = (int) DB::table('agencies')->insertGetId([
            'name' => 'QA-NOWAIT-' . uniqid(), 'type' => 1, 'country_id' => 0, 'app_owner_id' => $owner, 'coins' => 0,
            'phone' => (string) random_int(10000000, 99999999), 'phone_code' => '+20', 'status' => 1, 'is_frozen' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        Schema::enableForeignKeyConstraints();
        $this->agencies[] = $id;

        return $id;
    }

    /** another connection, which joins the newcomer to the agency and keeps the row locked (not committed) */
    private function joinFromAnotherConnectionWhenTheAgencyIsHeld(): void
    {
        config(['database.connections.qa_other' => config('database.connections.mysql')]);
        $this->other = DB::connection('qa_other');
        $fired = false;
        DB::connection()->beforeExecuting(function (string $sql) use (&$fired) {
            // the agency is being locked: a member joins meanwhile (his row stays locked by the other connection)
            if (! $fired && str_starts_with($sql, 'select * from `agencies`') && str_contains($sql, 'for update')) {
                $fired = true;
                $this->other->beginTransaction();
                $this->other->table('users')->where('id', $this->newcomer)->update(['agency_id' => $this->agency]);
            }
        });
    }

    private function deleted(): bool
    {
        return DB::table('agencies')->where('id', $this->agency)->whereNotNull('deleted_at')->exists();
    }

    /**
     * NOWAIT and [-1]: a member's row locked elsewhere is a change, answered at once: the deletion starts over, meets it again and is refused
     * in the admin's words, in far less than one lock wait. Waiting for it (FOR UPDATE) would hold the agency for two lock waits; taking it as
     * "the same people" would go on and wait for that row when the members move (an error of the database, not a refusal).
     */
    public function test_a_member_row_locked_elsewhere_is_a_change_answered_at_once(): void
    {
        DB::statement('SET SESSION innodb_lock_wait_timeout = ' . self::WAIT_S);
        $this->joinFromAnotherConnectionWhenTheAgencyIsHeld();

        $start = microtime(true);
        try {
            app(AgencyDeletion::class)->delete($this->agency, $this->target);
            $this->fail('the deletion went on while a member was joining');
        } catch (AgencyDeletionRefused $refused) {
            $this->assertSame(__('agencyapp::dashboard.delete_agency_members_changed'), $refused->getMessage());
        }
        $took = microtime(true) - $start;

        $this->assertLessThan(self::WAIT_S - 1, $took, "it waited for the member's row ({$took} s)");
        $this->assertFalse($this->deleted());
    }

    /**
     * D5 (Adam 11-14): only the read AFTER the agency is held goes without waiting. The first locks, on its people one by one before the
     * agency, wait: a member's row held for a moment elsewhere (a salary pass, a join that is let go) is waited for and the deletion goes
     * through. A NOWAIT there would answer 3572 at once and refuse a deletion nothing stood in the way of. Two real processes: the holder
     * holds the member's row until the deletion waits for it (seen by the database, not a sleep), then lets it go with nothing written.
     */
    public function test_the_first_lock_of_its_people_waits_for_a_member_held_elsewhere_and_goes_through(): void
    {
        $member = $this->users[2];
        $this->assertSame($this->agency, (int) DB::table('users')->where('id', $member)->value('agency_id'));

        $round = \Tests\Support\TwoProcessRace::run(base_path('Modules/AgencyApp/Tests/Support/host_transfer_race_worker.php'),
            ['hold-user', (string) $member, '--hold-at=users', '--held={barrier}.held', '--me={barrier}.a', '--other={barrier}.b'],
            ['delete', (string) $this->agency, (string) $this->target, '--start={barrier}.held', '--me={barrier}.b'],
            1, ['ready' => true, 'timeout' => 90])[0];
        $answers = [trim((string) $round['a']['out']) ?: trim((string) $round['a']['stderr']), trim((string) $round['b']['out']) ?: trim((string) $round['b']['stderr'])];

        $this->assertSame(['DONE', 'DONE'], $answers, 'the holder was waited for (it lets go only then), and the deletion went through');
        $this->assertTrue($this->deleted());
        $this->assertSame($this->target, (int) DB::table('users')->where('id', $member)->value('agency_id'), 'the member moved');
    }

    /** an error of the database that is no lock is not "its people changed": it reaches the caller as it is, nothing deleted */
    public function test_another_error_of_the_database_is_not_taken_for_a_change(): void
    {
        DB::connection()->beforeExecuting(function (string $sql) {
            if (str_contains($sql, 'for update nowait')) {
                $pdo = new \PDOException('SQLSTATE[42S02]: Base table or view not found: 1146 qa');
                $pdo->errorInfo = ['42S02', 1146, 'qa'];
                throw new QueryException('mysql', $sql, [], $pdo);
            }
        });

        try {
            app(AgencyDeletion::class)->delete($this->agency, $this->target);
            $this->fail('the deletion went through');
        } catch (AgencyDeletionRefused $refused) {
            $this->fail('an error of the database was taken for a change of its people: ' . $refused->getMessage());
        } catch (QueryException $e) {
            $this->assertSame(1146, (int) $e->errorInfo[1]);
        }
        $this->assertFalse($this->deleted());
    }

    /**
     * Exactly its people are locked, in id order (the order every lock of users takes in the family), and no other user: when the agency
     * is about to be locked, another connection finds its owner and its member held, and the user between them (the target's owner) and
     * the one after them (the newcomer) free. One statement for all of them (where id in) is the optimizer's choice: on the test server's
     * small table (4 users) MySQL 8.0.46 scanned the whole primary key, with the hint or without it, and held all four (11-14); this
     * database's statistics take a range there, so the parent is red on the server.
     */
    public function test_exactly_its_people_are_locked_in_id_order_and_no_other_user(): void
    {
        [$owner, $between, $member, $after] = $this->users;
        $this->assertSame($this->newcomer, $after);

        $locked = [];
        $held = null;
        // the locks of users taken before the agency is locked (after it, the move and the settler have their own)
        DB::listen(function ($query) use (&$locked, &$held) {
            if ($held === null && str_contains($query->sql, 'from `users`') && str_contains($query->sql, 'for update') && ! str_contains($query->sql, '`agency_id`')) {
                array_push($locked, ...array_map('intval', $query->bindings));
            }
        });
        config(['database.connections.qa_other' => config('database.connections.mysql')]);
        $this->other = DB::connection('qa_other');
        DB::connection()->beforeExecuting(function (string $sql) use (&$held, $owner, $between, $member, $after) {
            if ($held === null && str_starts_with($sql, 'select * from `agencies`') && str_contains($sql, 'for update')) {
                $held = [];
                foreach (['owner' => $owner, 'between' => $between, 'member' => $member, 'after' => $after] as $who => $id) {
                    $this->other->beginTransaction();
                    try {
                        $this->other->table('users')->where('id', $id)->lock('for update nowait')->value('id');
                        $held[$who] = false;
                    } catch (QueryException) {
                        $held[$who] = true;
                    }
                    $this->other->rollBack();
                }
            }
        });

        app(AgencyDeletion::class)->delete($this->agency, $this->target);

        $this->assertSame(['owner' => true, 'between' => false, 'member' => true, 'after' => false], $held, 'the users held while the agency is locked');
        $this->assertSame([$owner, $member], $locked, 'its people, in id order');
        $this->assertTrue($this->deleted());
    }
}
