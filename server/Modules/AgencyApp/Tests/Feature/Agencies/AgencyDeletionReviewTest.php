<?php

namespace Modules\AgencyApp\Tests\Feature\Agencies;

use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Modules\AgencyApp\Entities\UserTargetEarning;
use Modules\AgencyApp\Services\Agencies\AgencyDeletion;
use Modules\AgencyApp\Services\Agencies\AgencyDeletionRefused;
use Modules\AgencyApp\Services\Agencies\AgencyMembersMove;
use Modules\AgencyApp\Services\AgencyWalletHelper;
use Tests\TestCase;

/**
 * Youssef's review of the deletion (11-13): a late commission and the wallet of a deleted agency, the agency's coins, the keys of the late
 * profit lines, a queue that cannot be asked, and the members' move (the owner's join row, the month closed as a transfer).
 */
class AgencyDeletionReviewTest extends TestCase
{
    use DatabaseTransactions;

    private User $owner;

    private int $agency;

    private int $target;

    /** @var list<array<int, mixed>> */
    private array $forfeits = [];

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->owner = User::factory()->create();
        $this->agency = $this->agencyRow($this->owner->id);
        $this->target = $this->agencyRow(User::factory()->create()->id);
        DB::table('users')->where('id', $this->owner->id)->update(['agency_id' => $this->agency]);
    }

    private function agencyRow(?int $owner): int
    {
        Schema::disableForeignKeyConstraints();
        $id = (int) DB::table('agencies')->insertGetId([
            'name' => 'QA-REVIEW-' . uniqid(), 'type' => 1, 'country_id' => 0, 'app_owner_id' => $owner, 'coins' => 0,
            'phone' => (string) random_int(10000000, 99999999), 'phone_code' => '+20', 'status' => 1, 'is_frozen' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        Schema::enableForeignKeyConstraints();

        return $id;
    }

    private function withLedger(?callable $ledger, callable $run): void
    {
        $calls = new \ReflectionProperty(FeatureCalls::class, 'calls');
        $saved = $calls->getValue();
        try {
            $list = $saved;
            if ($ledger === null) {
                unset($list['wallet.record_forfeit']);
            } else {
                $list['wallet.record_forfeit'] = ['owner' => 'wallet', 'fn' => $ledger];
            }
            $calls->setValue(null, $list);
            $run();
        } finally {
            $calls->setValue(null, $saved);
        }
    }

    private function fakeLedger(): callable
    {
        return function (...$args) {
            $this->assertGreaterThan(0, DB::transactionLevel(), 'the line is written inside a transaction');
            $this->forfeits[] = $args;

            return 'qa-txn';
        };
    }

    private function refusal(callable $delete): string
    {
        try {
            $delete();
        } catch (AgencyDeletionRefused $refused) {
            return $refused->getMessage();
        }
        $this->fail('the deletion was not refused');
    }

    private function credit(int $agencyId, string $usd, ?string $operation): void
    {
        FeatureCalls::call('agency.credit_commission', null, $agencyId, $usd, 'agency_owner', null, $operation, null);
    }

    private function deleted(): bool
    {
        return DB::table('agencies')->where('id', $this->agency)->whereNotNull('deleted_at')->exists();
    }

    /** Q1: the commission reads the agency under the lock the deletion takes: one deleted while the credit waited is the app's profit */
    public function test_a_commission_reads_the_agency_under_its_lock_and_a_deleted_one_is_the_apps_profit(): void
    {
        DB::table('agency_wallets')->insert(['agency_id' => $this->agency, 'balance' => 0, 'cut_amount' => 0, 'pending_amount' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $locked = [];
        DB::listen(function ($query) use (&$locked) {
            if (str_contains($query->sql, 'from `agencies`') && str_contains($query->sql, 'for update')) {
                $locked[] = $query->sql;
            }
        });
        $fired = false;
        DB::connection()->beforeExecuting(function ($sql) use (&$fired) {
            // the deletion commits while the credit waits for the agency's row
            if (! $fired && str_contains($sql, 'from `agencies`') && str_contains($sql, 'for update')) {
                $fired = true;
                DB::table('agencies')->where('id', $this->agency)->update(['deleted_at' => now()]);
            }
        });

        $this->withLedger($this->fakeLedger(), fn () => $this->credit($this->agency, '5.0000', 'op-race-1'));

        $this->assertTrue($fired, 'the credit locks the agency\'s row');
        $this->assertNotSame([], $locked);
        $this->assertCount(1, $this->forfeits, 'the profit line is written');
        $this->assertSame([null, 'usd', '5.0000'], array_slice($this->forfeits[0], 0, 3), 'on the agency\'s own account');
        $this->assertEquals(0, (float) DB::table('agency_wallets')->where('agency_id', $this->agency)->value('balance'), 'nothing landed in the dead wallet');
    }

    /** Q1: the wallet of a deleted agency takes no write at all */
    public function test_the_wallet_of_a_deleted_agency_takes_no_write(): void
    {
        DB::table('agencies')->where('id', $this->agency)->update(['deleted_at' => now()]);
        foreach ([
            'credit' => fn () => AgencyWalletHelper::addBalance($this->agency, '1.0000', 'agency_owner', null, 'op-dead-1'),
            'cut' => fn () => AgencyWalletHelper::adjustPaid($this->agency, '1.00', 'qa'),
            'hold' => fn () => AgencyWalletHelper::reserve($this->agency, '1.00', 'qa'),
        ] as $what => $write) {
            $threw = false;
            try {
                $write();
            } catch (\RuntimeException) {
                $threw = true;
            }
            $this->assertTrue($threw, $what);
        }
        $this->assertFalse(DB::table('agency_wallets')->where('agency_id', $this->agency)->exists());
    }

    /** W2 (Adam 11-13): an agency that is not there at all has no wallet either: every write is refused in the wallet's own words, nothing written */
    public function test_the_wallet_of_an_agency_that_is_not_there_takes_no_write(): void
    {
        $gone = (int) DB::table('agencies')->max('id') + 1000;
        foreach ([
            'credit' => fn () => AgencyWalletHelper::addBalance($gone, '1.0000', 'agency_owner', null, 'op-none-1'),
            'cut' => fn () => AgencyWalletHelper::adjustPaid($gone, '1.00', 'qa'),
            'hold' => fn () => AgencyWalletHelper::reserve($gone, '1.00', 'qa'),
            'settle' => fn () => AgencyWalletHelper::settleReservation($gone, '1.00', true, 'qa'),
        ] as $what => $write) {
            try {
                $write();
                $this->fail("{$what}: written for an agency that is not there");
            } catch (\RuntimeException $refused) {
                $this->assertSame('Agency wallet is only available for a host agency (type=1).', $refused->getMessage(), $what);
            }
        }
        $this->assertFalse(DB::table('agency_wallets')->where('agency_id', $gone)->exists());
    }

    /** Q2, A12 and Adam: a late line's key is its operation's; with none it is what the credit is, so a job delivered twice is one line */
    public function test_a_late_commission_is_keyed_by_its_operation_or_by_what_it_is(): void
    {
        app(AgencyDeletion::class)->delete($this->agency, null);
        $credit = fn (string $usd, ?string $operation, $related = null, ?int $host = null) => FeatureCalls::call('agency.credit_commission', null, $this->agency, $usd, 'agency_owner', $related, $operation, $host);
        $this->withLedger($this->fakeLedger(), function () use ($credit) {
            $credit('3.5000', '');            // 0
            $credit('3.5000', '');            // 1: the same job delivered again
            $credit('3.5000', null);          // 2: no operation either way
            $credit('4.0000', '');            // 3: another amount
            $credit('3.5000', '', 77);        // 4: another source line
            $credit('3.5000', '', null, 9);   // 5: another host
            $credit('3.5000', 'op-a');        // 6
            $credit('3.5000', 'op-a');        // 7
            $credit('3.5000', 'op-b');        // 8
        });

        $keys = array_column($this->forfeits, 4);
        $this->assertCount(9, $keys);
        $this->assertSame([$keys[0], $keys[0]], [$keys[1], $keys[2]], 'the same credit with no operation, delivered again, is one line');
        $this->assertCount(4, array_unique([$keys[0], $keys[3], $keys[4], $keys[5]]), 'another amount, source line or host is another line');
        $this->assertSame($keys[6], $keys[7], 'the same operation twice is one line (the ledger keeps the first)');
        $this->assertNotSame($keys[6], $keys[8], 'two operations of the same amount are two lines');
        $this->assertNotContains($keys[6], [$keys[0], $keys[3], $keys[4], $keys[5]]);
        foreach ($this->forfeits as [$user, $unit, $usd, $reason, $key]) {
            $this->assertMatchesRegularExpression('/^account_deleted_agency_' . $this->agency . '_late_[0-9a-f]{12}$/', $reason);
            $this->assertSame('forfeit:agency:' . $this->agency . ':1:agencies:' . substr($reason, strlen('account_deleted_')), $key);
        }
    }

    /** P3/W2: a credit for an agency that is not there is no error and writes nothing */
    public function test_a_credit_for_an_agency_that_is_not_there_writes_nothing(): void
    {
        $gone = (int) DB::table('agencies')->max('id') + 1000;
        $this->withLedger($this->fakeLedger(), fn () => $this->credit($gone, '5.0000', 'op-gone'));

        $this->assertSame([], $this->forfeits);
        $this->assertFalse(DB::table('agency_wallets')->where('agency_id', $gone)->exists());
    }

    /** P5: a late credit of nothing, or below nothing, writes no profit line */
    public function test_a_late_credit_of_nothing_writes_no_line(): void
    {
        app(AgencyDeletion::class)->delete($this->agency, null);
        Log::spy();
        $this->withLedger($this->fakeLedger(), function () {
            $this->credit($this->agency, '0.0000', 'op-zero');
            $this->credit($this->agency, '-2.0000', 'op-minus');
            $this->assertFalse(AgencyDeletion::forfeitLateCredit($this->agency, '0.0000', 'op-zero'));
        });

        $this->assertSame([], $this->forfeits);
        Log::shouldNotHaveReceived('error');
    }

    /** D3, then the entity's own account (Walid 11-13): dollars and an owner id whose user is gone are recorded on the agency itself, and it is deleted */
    public function test_dollars_with_an_owner_whose_user_is_gone_are_recorded_on_the_agency(): void
    {
        DB::table('agency_wallets')->insert(['agency_id' => $this->agency, 'balance' => 12, 'cut_amount' => 0, 'pending_amount' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $gone = User::factory()->create()->id;
        DB::table('users')->where('id', $gone)->delete();
        DB::table('agencies')->where('id', $this->agency)->update(['app_owner_id' => $gone]);
        DB::table('users')->where('id', $this->owner->id)->update(['agency_id' => 0]);

        $this->withLedger($this->fakeLedger(), fn () => app(AgencyDeletion::class)->delete($this->agency, null));

        $this->assertSame([[null, 'usd', '12.00', 'account_deleted_agency_' . $this->agency, 'forfeit:agency:' . $this->agency . ':1:agencies:agency_' . $this->agency]], $this->forfeits);
        $this->assertTrue($this->deleted());
    }

    /**
     * A13: a late commission with no ledger is logged and never thrown at the job. A14 is gone with the owner (Walid 11-13): the line sits on the agency's
     * own account, so a late commission of an agency with no owner, or an owner whose user is gone, is written all the same.
     */
    public function test_a_late_commission_without_the_ledger_is_logged_and_needs_no_owner(): void
    {
        app(AgencyDeletion::class)->delete($this->agency, null);
        Log::spy();

        $this->withLedger(null, function () {
            $this->assertFalse(AgencyDeletion::forfeitLateCredit($this->agency, '2.0000', 'op-x'));
            $this->credit($this->agency, '2.0000', 'op-x');
        });
        $this->assertSame([], $this->forfeits);
        Log::shouldHaveReceived('error')->once();

        DB::table('agencies')->where('id', $this->agency)->update(['app_owner_id' => null]);
        $this->withLedger($this->fakeLedger(), fn () => $this->assertTrue(AgencyDeletion::forfeitLateCredit($this->agency, '2.0000', 'op-y')));
        $missing = User::factory()->create()->id;
        DB::table('users')->where('id', $missing)->delete();
        DB::table('agencies')->where('id', $this->agency)->update(['app_owner_id' => $missing]);
        $this->withLedger($this->fakeLedger(), fn () => $this->assertTrue(AgencyDeletion::forfeitLateCredit($this->agency, '2.0000', 'op-z')));

        $this->assertSame([null, null], array_column($this->forfeits, 0), 'both on the agency\'s own account: the call names no user');
        Log::shouldHaveReceived('error')->once();
    }

    /** a late settling opens only for an agency that is gone: a live one is refused by the base (AgencySettler::gone), nothing written */
    public function test_a_late_credit_of_a_live_agency_is_refused(): void
    {
        $this->withLedger($this->fakeLedger(), function () {
            try {
                AgencyDeletion::forfeitLateCredit($this->agency, '2.0000', 'op-live');
                $this->fail('a live agency was settled late');
            } catch (\LogicException $e) {
                $this->assertStringContainsString('is not gone', $e->getMessage());
            }
        });

        $this->assertSame([], $this->forfeits);
    }

    /** Q3: the agency's coins are the app's profit too, in coins, then the agency holds none */
    public function test_the_agencys_coins_become_the_apps_profit_in_coins(): void
    {
        DB::table('agencies')->where('id', $this->agency)->update(['coins' => 5000]);
        $this->withLedger($this->fakeLedger(), fn () => app(AgencyDeletion::class)->delete($this->agency, null));

        $this->assertSame([[null, 'coins', 5000, 'account_deleted_agency_coins_' . $this->agency, 'forfeit:agency:' . $this->agency . ':1:agencies:agency_coins_' . $this->agency]], $this->forfeits);
        $this->assertSame(0, (int) DB::table('agencies')->where('id', $this->agency)->value('coins'));
        $this->assertTrue($this->deleted());
    }

    /** Q3: coins with no ledger refuse the deletion, and they stay; with no owner they are recorded on the agency's own account */
    public function test_coins_without_the_ledger_refuse_the_deletion_and_need_no_owner(): void
    {
        DB::table('agencies')->where('id', $this->agency)->update(['coins' => 5000]);
        $this->withLedger(null, function () {
            $this->assertSame(__('agencyapp::dashboard.delete_agency_no_forfeit_coins', ['coins' => '5000']), $this->refusal(fn () => app(AgencyDeletion::class)->delete($this->agency, null)));
        });
        $this->assertSame([], $this->forfeits);
        $this->assertSame(5000, (int) DB::table('agencies')->where('id', $this->agency)->value('coins'));
        $this->assertFalse($this->deleted());

        DB::table('agencies')->where('id', $this->agency)->update(['app_owner_id' => null]);
        DB::table('users')->where('id', $this->owner->id)->update(['agency_id' => 0]);
        $this->withLedger($this->fakeLedger(), fn () => app(AgencyDeletion::class)->delete($this->agency, null));
        $this->assertSame([[null, 'coins', 5000, 'account_deleted_agency_coins_' . $this->agency, 'forfeit:agency:' . $this->agency . ':1:agencies:agency_coins_' . $this->agency]], $this->forfeits);
        $this->assertSame(0, (int) DB::table('agencies')->where('id', $this->agency)->value('coins'));
        $this->assertTrue($this->deleted());
    }

    /** A04: a queue that cannot be asked is no reason to delete blind */
    public function test_a_queue_that_cannot_be_asked_refuses_the_deletion(): void
    {
        Queue::shouldReceive('size')->andThrow(new \RuntimeException('the queue is down'));

        $this->assertSame(__('agencyapp::dashboard.delete_agency_wallet_busy'), $this->refusal(fn () => app(AgencyDeletion::class)->delete($this->agency, null)));
        $this->assertFalse($this->deleted());
    }

    /** M03: the members' join rows are closed, the owner's (he is no member) stays open */
    public function test_the_owners_join_row_stays_open_when_the_members_move(): void
    {
        $member = User::factory()->create(['agency_id' => $this->agency, 'type_user' => 1, 'is_host' => 1]);
        foreach ([$this->owner->id, $member->id] as $user) {
            \Modules\AgencyApp\Entities\UsersJoinedAgency::create(['user_id' => $user, 'agency_id' => $this->agency, 'type' => \Modules\AgencyApp\Entities\UsersJoinedAgency::JOINED_AS_MEMBER, 'join_date' => now()->subMonth()]);
        }

        $this->assertSame(1, DB::transaction(fn () => AgencyMembersMove::moveAll($this->agency, $this->target)));

        $open = fn (int $user) => DB::table('users_joined_agencies')->where(['user_id' => $user, 'agency_id' => $this->agency])->whereNull('leave_date')->exists();
        $this->assertFalse($open($member->id), 'the member left');
        $this->assertTrue($open($this->owner->id), 'the owner did not');
    }

    /** M04: a moved member's month in the old agency is closed as a transfer (he carries it to the new one) */
    public function test_a_moved_members_month_is_closed_as_a_transfer(): void
    {
        $member = User::factory()->create(['agency_id' => $this->agency, 'type_user' => 1, 'is_host' => 1]);
        $row = (int) DB::table('user_target_earnings')->insertGetId([
            'user_id' => $member->id, 'user_agency_id' => $this->agency, 'month' => now()->month, 'year' => now()->year, 'achieved_diamond' => 40000,
            'earning_usd' => 0, 'agency_earning_usd' => 0, 'is_finished' => 0, 'period_type' => 'monthly', 'created_at' => now(), 'updated_at' => now(),
        ]);

        app(AgencyDeletion::class)->delete($this->agency, $this->target);

        $closed = DB::table('user_target_earnings')->where('id', $row)->first(['is_finished', 'closed_by']);
        $this->assertSame([1, UserTargetEarning::CLOSED_BY_TRANSFERRED], [(int) $closed->is_finished, $closed->closed_by]);
    }

    /** the locks of a deletion in the order they were taken: [table, ids bound] */
    private function lockLog(array &$log): void
    {
        DB::listen(function ($query) use (&$log) {
            if (str_contains($query->sql, 'for update') && preg_match('/from `(users|agencies)`/', $query->sql, $m)) {
                $log[] = [$m[1], array_map('intval', array_filter($query->bindings, 'is_numeric'))];
            }
        });
    }

    /** the users first, the members and the owner, then the agency: the order a member's salary pass locks in */
    public function test_the_deletion_locks_its_people_before_the_agency(): void
    {
        $member = User::factory()->create(['agency_id' => $this->agency, 'type_user' => 1, 'is_host' => 1]);
        $log = [];
        $this->lockLog($log);

        app(AgencyDeletion::class)->delete($this->agency, $this->target);

        // one row at a time, by id in order (since 1.7.60): every users lock comes before the first agencies lock
        $firstAgency = array_search('agencies', array_column($log, 0), true);
        $this->assertNotFalse($firstAgency, 'the agency is locked ' . json_encode($log));
        $this->assertGreaterThan(0, $firstAgency, 'the users are locked first ' . json_encode($log));
        $people = array_merge(...array_map(fn ($e) => $e[1], array_filter(array_slice($log, 0, $firstAgency), fn ($e) => $e[0] === 'users')));
        $this->assertContains($member->id, $people);
        $this->assertContains($this->owner->id, $people, 'the owner too (he is taken out)');
        $sorted = $people;
        sort($sorted);
        $this->assertSame($sorted, $people, 'in the order of their ids');
        $this->assertContains($this->agency, $log[$firstAgency][1], 'then the agency');
    }

    /** an owner who is no member of his agency is written all the same (the observer takes him out): his row is locked first too */
    public function test_an_owner_who_is_no_member_is_locked_before_the_agency(): void
    {
        DB::table('users')->where('id', $this->owner->id)->update(['agency_id' => 0]);
        $log = [];
        $this->lockLog($log);

        app(AgencyDeletion::class)->delete($this->agency, null);

        $this->assertSame('users', $log[0][0]);
        $this->assertContains($this->owner->id, $log[0][1]);
    }

    /** a member who joins between the read and the locks: the deletion starts over, and his row is locked before the agency this time */
    public function test_a_member_who_joins_meanwhile_starts_the_deletion_over(): void
    {
        $member = User::factory()->create(['agency_id' => $this->agency, 'type_user' => 1, 'is_host' => 1]);
        $joiner = User::factory()->create(['agency_id' => 0, 'type_user' => 1, 'is_host' => 1]);
        $joined = false;
        DB::listen(function ($query) use (&$joined, $joiner) {
            // right after the deletion read its people, before its locks: he joins
            if (! $joined && str_starts_with($query->sql, 'select `id` from `users` where `agency_id`') && ! str_contains($query->sql, 'for update')) {
                $joined = true;
                DB::table('users')->where('id', $joiner->id)->update(['agency_id' => $this->agency]);
            }
        });
        $log = [];
        $this->lockLog($log);

        $done = app(AgencyDeletion::class)->delete($this->agency, $this->target);

        $this->assertTrue($joined);
        $this->assertSame(2, $done['moved'], 'both members moved');
        $this->assertSame([$this->target, $this->target], [(int) $member->fresh()->agency_id, (int) $joiner->fresh()->agency_id]);
        $agencyLocks = array_keys(array_filter($log, fn ($l) => $l[0] === 'agencies' && in_array($this->agency, $l[1], true)));
        $lastAgencyLock = end($agencyLocks);
        $joinerFirst = null;
        foreach ($log as $k => $l) {
            if ($l[0] === 'users' && in_array($joiner->id, $l[1], true)) {
                $joinerFirst = $k;
                break;
            }
        }
        $this->assertNotNull($joinerFirst);
        $this->assertLessThan($lastAgencyLock, $joinerFirst, 'the joiner is locked before the agency in the attempt that went through');
    }

    /** members who keep changing: once more, then refused in the admin's words, nothing deleted */
    public function test_members_who_keep_changing_refuse_the_deletion(): void
    {
        $n = 0;
        DB::listen(function ($query) use (&$n) {
            // after each read of its people, before the locks: someone joins
            if ($n < 2 && str_starts_with($query->sql, 'select `id` from `users` where `agency_id`') && ! str_contains($query->sql, 'for update')) {
                $n++;
                DB::table('users')->where('id', User::factory()->create(['agency_id' => 0])->id)->update(['agency_id' => $this->agency]);
            }
        });

        $this->assertSame(__('agencyapp::dashboard.delete_agency_members_changed'), $this->refusal(fn () => app(AgencyDeletion::class)->delete($this->agency, $this->target)));
        $this->assertSame(2, $n, 'tried twice');
        $this->assertFalse($this->deleted());
    }

    /** a BD account row (admin_users, type bd), as the BD feature keeps it: the deletion only locks it */
    private function bdRow(): int
    {
        return (int) DB::table('admin_users')->insertGetId([
            'password' => '$2y$04$abcdefghijklmnopqrstuuJ4yR6n7Lw1nq3QK0o5H2n0jH2J1xYVq', 'name' => 'QA-REVIEW-BD-' . uniqid(), 'type' => 'bd', 'app_id' => null,
            'country_id' => 0, 'earnings_transfer_enabled' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** the locks of a deletion, the BD's row too: [table, ids bound] */
    private function familyLockLog(array &$log): void
    {
        DB::listen(function ($query) use (&$log) {
            if (str_contains($query->sql, 'for update') && preg_match('/from `(users|admin_users|agencies)`/', $query->sql, $m)) {
                $log[] = [$m[1], array_map('intval', array_filter($query->bindings, 'is_numeric'))];
            }
        });
    }

    /**
     * Adam 11-13, a deadlock: the salary pass the deletion runs for a member who moves writes the BD's line, which locks the BD. Taken after
     * the agency, it met a BD's deletion (his user, the BD, then his agencies) the other way round. The deletion holds the agency's BD after
     * its people and before the agency, the order of the whole family.
     */
    public function test_the_deletion_locks_the_agencys_bd_after_its_people_and_before_the_agency(): void
    {
        $bd = $this->bdRow();
        DB::table('agencies')->where('id', $this->agency)->update(['bd_id' => $bd]);
        User::factory()->create(['agency_id' => $this->agency, 'type_user' => 1, 'is_host' => 1]);
        $log = [];
        $this->familyLockLog($log);

        app(AgencyDeletion::class)->delete($this->agency, $this->target);

        $tables = array_column($log, 0);
        $bdAt = array_search('admin_users', $tables, true);
        $agencyAt = null;
        foreach ($log as $k => [$table, $ids]) {
            if ($table === 'agencies' && in_array($this->agency, $ids, true)) {
                $agencyAt = $k;
                break;
            }
        }
        $this->assertSame('users', $tables[0], 'its people first');
        $this->assertNotFalse($bdAt, 'the BD is locked');
        $this->assertSame([$bd], $log[$bdAt][1], 'the agency\'s own BD');
        $this->assertLessThan($agencyAt, $bdAt, 'the BD before the agency');
        $this->assertTrue($this->deleted());
    }

    /** an agency with no BD locks no BD */
    public function test_an_agency_with_no_bd_locks_no_bd(): void
    {
        $log = [];
        $this->familyLockLog($log);

        app(AgencyDeletion::class)->delete($this->agency, null);

        $this->assertNotContains('admin_users', array_column($log, 0));
        $this->assertTrue($this->deleted());
    }

    /** its BD changes between the read and the locks (his deletion moved the agency): the deletion starts over and holds the new BD */
    public function test_a_bd_that_changes_meanwhile_starts_the_deletion_over_with_the_new_bd(): void
    {
        $old = $this->bdRow();
        $new = $this->bdRow();
        DB::table('agencies')->where('id', $this->agency)->update(['bd_id' => $old]);
        $moved = false;
        DB::listen(function ($query) use (&$moved, $new) {
            // right after the deletion read its BD, before its locks: the BD's deletion moves the agency to another BD
            if (! $moved && str_starts_with($query->sql, 'select `bd_id` from `agencies`') && ! str_contains($query->sql, 'for update')) {
                $moved = true;
                DB::table('agencies')->where('id', $this->agency)->update(['bd_id' => $new]);
            }
        });
        $log = [];
        $this->familyLockLog($log);

        app(AgencyDeletion::class)->delete($this->agency, null);

        $this->assertTrue($moved);
        $this->assertTrue($this->deleted());
        $bdLocks = array_values(array_filter($log, fn ($l) => $l[0] === 'admin_users'));
        $this->assertSame([[$old], [$new]], array_column($bdLocks, 1), 'the old BD in the first try, the new one in the try that went through');
    }

    /** a BD that keeps changing: once more, then refused in the admin's words, nothing deleted */
    public function test_a_bd_that_keeps_changing_refuses_the_deletion(): void
    {
        $bds = [$this->bdRow(), $this->bdRow(), $this->bdRow()];
        DB::table('agencies')->where('id', $this->agency)->update(['bd_id' => $bds[0]]);
        $n = 0;
        DB::listen(function ($query) use (&$n, $bds) {
            if ($n < 2 && str_starts_with($query->sql, 'select `bd_id` from `agencies`') && ! str_contains($query->sql, 'for update')) {
                $n++;
                DB::table('agencies')->where('id', $this->agency)->update(['bd_id' => $bds[$n]]);
            }
        });

        $this->assertSame(__('agencyapp::dashboard.delete_agency_bd_changed'), $this->refusal(fn () => app(AgencyDeletion::class)->delete($this->agency, null)));
        $this->assertSame(2, $n, 'tried twice');
        $this->assertFalse($this->deleted());
    }
}
