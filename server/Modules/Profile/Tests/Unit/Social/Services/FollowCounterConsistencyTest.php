<?php

namespace Modules\Profile\Tests\Unit\Social\Services;

use Modules\Profile\Social\Support\UserFollowHelper;
use Modules\Profile\Social\Entities\Follow;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The profile numbers (Followers / Following / Friends) must equal the rows behind them, and two writers of the same
 * user must never leave a stale count behind.
 */
class FollowCounterConsistencyTest extends TestCase
{
    use RefreshDatabase;

    private function edge(int $from, int $to, int $status = 1): void
    {
        Follow::query()->create(['user_id' => $from, 'followed_user_id' => $to, 'status' => $status]);
    }

    private function befriend(int $a, int $b): void
    {
        DB::table('f_profile__friendships')->insert(['user_a_id' => min($a, $b), 'user_b_id' => max($a, $b), 'created_at' => now(), 'updated_at' => now()]);
    }

    private function counters(int $id): array
    {
        $r = DB::table('users')->where('id', $id)->first(['number_of_fans', 'number_of_followings', 'number_of_friends']);

        return [(int) $r->number_of_fans, (int) $r->number_of_followings, (int) $r->number_of_friends];
    }

    public function test_deleted_accounts_are_not_counted_as_followers_or_followings(): void
    {
        $me = User::factory()->create();
        $live = User::factory()->create();
        $gone = User::factory()->create();

        $this->edge($live->id, $me->id);
        $this->edge($gone->id, $me->id);
        $this->edge($me->id, $live->id);
        $this->edge($me->id, $gone->id);
        DB::table('f_profile__friendships')->insert([
            ['user_a_id' => min($me->id, $live->id), 'user_b_id' => max($me->id, $live->id), 'created_at' => now(), 'updated_at' => now()],
            ['user_a_id' => min($me->id, $gone->id), 'user_b_id' => max($me->id, $gone->id), 'created_at' => now(), 'updated_at' => now()],
        ]);
        $gone->delete();

        UserFollowHelper::updateCounts($me->fresh());

        $this->assertSame([1, 1, 1], $this->counters($me->id), 'fans/followings/friends must count live accounts only, like the lists');
    }

    public function test_update_counts_refreshes_the_model_it_was_given(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        $this->edge($other->id, $me->id);

        UserFollowHelper::updateCounts($me);

        $this->assertSame(1, (int) $me->number_of_fans);
        $this->assertFalse($me->isDirty(['number_of_fans', 'number_of_followings', 'number_of_friends']));
    }

    public function test_concurrent_follow_in_the_middle_of_a_recount_does_not_leave_a_stale_number(): void
    {
        $target = User::factory()->create();
        $first = User::factory()->create();
        $second = User::factory()->create();
        $this->edge($first->id, $target->id);

        $stale = $target->fresh();
        $armed = true;

        DB::listen(function ($query) use (&$armed, $target, $second) {
            if (!$armed || !str_contains(strtolower($query->sql), 'follows')) {
                return;
            }
            $armed = false;
            // the second follower commits and recounts while the first writer is still in the middle of its recount
            $this->edge($second->id, $target->id);
            UserFollowHelper::updateCounts(User::find($target->id));
        });

        UserFollowHelper::updateCounts($stale);

        $this->assertSame(2, DB::table('follows')->where('followed_user_id', $target->id)->count());
        $this->assertSame(2, $this->counters($target->id)[0], 'last writer must not overwrite the newer count with its stale one');
    }

    public function test_recalc_around_user_fixes_the_people_connected_to_a_vanished_account(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $this->edge($a->id, $b->id);
        $this->edge($b->id, $a->id);
        $this->befriend($a->id, $b->id);
        UserFollowHelper::updateCounts($a);
        UserFollowHelper::updateCounts($b);
        $this->assertSame([1, 1, 1], $this->counters($a->id));

        $b->delete();
        $this->assertSame(1, UserFollowHelper::recalcAroundUser($b->id));

        $this->assertSame([0, 0, 0], $this->counters($a->id));
    }

    public function test_dry_run_reports_drift_and_writes_nothing(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $this->edge($b->id, $a->id);
        DB::table('users')->where('id', $a->id)->update(['number_of_fans' => 9]); // b also drifts: its stored followings is 0 but the edge exists

        $this->artisan('users:recalc-follow-counters', ['--dry-run' => true])
            ->expectsOutputToContain('Would correct 2 users')
            ->assertExitCode(0);

        $this->assertSame(9, $this->counters($a->id)[0]);

        $this->artisan('users:recalc-follow-counters')->assertExitCode(0);
        $this->assertSame(1, $this->counters($a->id)[0]);
    }

    public function test_recount_locks_users_in_ascending_id_order(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $locks = [];
        DB::listen(function ($q) use (&$locks) {
            if (str_contains(strtolower($q->sql), 'for update') && str_contains($q->sql, 'users')) {
                $locks[] = (int) $q->bindings[0];
            }
        });

        UserFollowHelper::recalcIds([$b->id, $a->id]);

        $this->assertSame([min($a->id, $b->id), max($a->id, $b->id)], $locks);
    }

    public function test_update_counts_inside_a_caller_transaction_holds_no_lock_and_still_counts_after_commit(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        $this->edge($other->id, $me->id);
        $locked = false;
        DB::listen(function ($q) use (&$locked) {
            if (str_contains(strtolower($q->sql), 'for update')) {
                $locked = true;
            }
        });

        DB::transaction(function () use ($me, &$locked) {
            UserFollowHelper::updateCounts($me);
            $this->assertFalse($locked, 'no row lock may be taken while the caller transaction is open');
        });

        $this->assertSame(1, $this->counters($me->id)[0]);
    }

    public function test_no_code_moves_the_follow_counters_with_increment_or_plus_equals(): void
    {
        $root = base_path();
        $bad = [];
        foreach (['app', 'Modules'] as $dir) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator("$root/$dir", \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                if ($f->getExtension() !== 'php') {
                    continue;
                }
                $src = file_get_contents($f->getPathname());
                if (preg_match('/(increment|decrement)\w*\(\s*.number_of_(fans|followings|friends)|number_of_(fans|followings|friends)\s*(\+|-)=|.number_of_(fans|followings|friends).\s*=>\s*DB::raw/', $src)) {
                    $bad[] = $f->getPathname();
                }
            }
        }
        $this->assertSame([], $bad, 'follow counters are recounted from follows, never accumulated');
    }

    public function test_recalc_around_user_fixes_both_the_followers_and_the_followed_of_a_vanished_account(): void
    {
        $gone = User::factory()->create();
        $follower = User::factory()->create();
        $followed = User::factory()->create();
        $this->edge($follower->id, $gone->id);
        $this->edge($gone->id, $followed->id);
        UserFollowHelper::recalcIds([$follower->id, $followed->id, $gone->id]);
        $this->assertSame(1, $this->counters($follower->id)[1]);
        $this->assertSame(1, $this->counters($followed->id)[0]);

        $gone->delete();
        UserFollowHelper::recalcAroundUser($gone->id);

        $this->assertSame(0, $this->counters($follower->id)[1], 'whoever followed the vanished account');
        $this->assertSame(0, $this->counters($followed->id)[0], 'whoever the vanished account followed');
    }

    public function test_listener_recounts_the_neighbours_of_a_soft_and_a_hard_deleted_account(): void
    {
        $l = new \Modules\Profile\Social\Listeners\RecountFollowersAroundDeletedUser();

        foreach ([false, true] as $hard) {
            $gone = User::factory()->create();
            $fan = User::factory()->create();
            $this->edge($fan->id, $gone->id);
            $this->edge($gone->id, $fan->id);
            $this->befriend($fan->id, $gone->id);
            UserFollowHelper::recalcIds([$fan->id, $gone->id]);
            $this->assertSame([1, 1, 1], $this->counters($fan->id));

            $l->handleDeleting(new \App\Events\Users\UserDeleting($gone->id, $hard));
            if ($hard) {
                DB::table('users')->where('id', $gone->id)->delete();
            } else {
                $gone->delete();
            }
            $l->handleDeleted(new \App\Events\Users\UserDeleted($gone->id, $hard));

            $this->assertSame([0, 0, 0], $this->counters($fan->id), $hard ? 'hard delete' : 'soft delete');
            if ($hard) {
                $this->assertSame(0, DB::table('follows')->where('user_id', $gone->id)->orWhere('followed_user_id', $gone->id)->count(), 'no orphan edges');
            }
        }
    }

    public function test_number_of_fans_ignores_a_deleted_follower(): void
    {
        $me = User::factory()->create();
        $live = User::factory()->create();
        $gone = User::factory()->create();
        $this->edge($live->id, $me->id);
        $this->edge($gone->id, $me->id);
        $gone->delete();

        $this->assertSame(1, \Modules\Profile\Social\Api\Social::graph()->counts((int) $me->id)['fans']);
    }
}
