<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature\Social;

use Modules\Profile\Social\Api\ProfileVisits;
use App\Models\User;
use Modules\Profile\Tests\Support\HidesVisitsHolders;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Modules\Profile\Social\Jobs\UserVisitJob;
use Modules\Profile\Social\Services\EloquentProfileVisits;
use Tests\TestCase;

/**
 * Who looked at whose profile (the social feature's answer to the ProfileVisits port): one row per pair that every visit refreshes, the
 * visitor's "hide my visits" privilege, and the count the profile shows (the once-a-day rule is VisitsCountOncePerDayTest).
 */
final class ProfileVisitsPortTest extends TestCase
{
    use DatabaseTransactions;
    use HidesVisitsHolders;

    private function visits(): ProfileVisits
    {
        return app(ProfileVisits::class);
    }

    private function rows(User $owner): array
    {
        return DB::table('profile_visitors')->where('user_id', $owner->id)->get(['visitor_id', 'created_at', 'updated_at'])->all();
    }

    public function test_the_feature_binds_the_real_port(): void
    {
        $this->assertInstanceOf(EloquentProfileVisits::class, $this->visits());
    }

    public function test_a_second_visit_refreshes_the_one_row_of_the_pair(): void
    {
        [$visitor, $owner] = User::factory()->count(2)->create()->all();
        DB::table('profile_visitors')->insert(['user_id' => $owner->id, 'visitor_id' => $visitor->id, 'created_at' => '2026-01-01 10:00:00', 'updated_at' => '2026-01-01 10:00:00']);

        $this->visits()->logVisit($owner, $visitor->id);
        $this->visits()->logVisit($owner, $visitor->id);

        $rows = $this->rows($owner);
        $this->assertCount(1, $rows);
        $this->assertGreaterThan('2026-10-01', $rows[0]->updated_at);
        $this->assertGreaterThan('2026-10-01', $rows[0]->created_at, 'both stamps move, the way the sync of the pivot always did');
    }

    public function test_every_screen_visit_is_queued_the_day_it_counts_is_the_jobs_rule(): void
    {
        Bus::fake([UserVisitJob::class]);
        [$visitor, $owner] = User::factory()->count(2)->create()->all();

        $this->visits()->queueVisit($visitor->id, $owner->id);
        DB::table('profile_visitors')->insert(['user_id' => $owner->id, 'visitor_id' => $visitor->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->visits()->queueVisit($visitor->id, $owner->id);

        Bus::assertDispatchedTimes(UserVisitJob::class, 2);
    }

    public function test_a_visitor_with_hidden_visits_leaves_nothing_and_a_plain_one_is_written_and_told_each_time(): void
    {
        [$hider, $plain, $owner] = User::factory()->count(3)->create()->all();
        $this->holders([$hider->id]);
        (app()->instance(\Modules\Profile\Social\Services\SocialNotifier::class, app(\Modules\Profile\Social\Services\SocialNotifier::class) instanceof \Mockery\MockInterface ? app(\Modules\Profile\Social\Services\SocialNotifier::class) : \Mockery::mock(\Modules\Profile\Social\Services\SocialNotifier::class)))->shouldReceive('visitProfile')->twice();

        $this->visits()->recordVisit($hider, $owner);
        $this->assertSame([], $this->rows($owner));

        $this->visits()->recordVisit($plain, $owner);
        $this->visits()->recordVisit($plain, $owner);
        $this->assertCount(1, $this->rows($owner));
    }

    public function test_the_count_is_the_visitors_who_still_have_an_account(): void
    {
        [$owner, $a, $b, $gone] = User::factory()->count(4)->create()->all();
        foreach ([$a, $b, $gone] as $v) {
            DB::table('profile_visitors')->insert(['user_id' => $owner->id, 'visitor_id' => $v->id, 'created_at' => now(), 'updated_at' => now()]);
        }
        $gone->delete();

        $this->assertSame(2, $this->visits()->count($owner->id));
        $this->assertSame(2, $this->visits()->count($owner->id), 'the same as the relation the profile used to count');
        $this->assertSame(0, $this->visits()->count(0));
    }

    public function test_the_period_count_is_what_the_agency_dashboards_counted(): void
    {
        [$host, $a, $b] = User::factory()->count(3)->create()->all();
        DB::table('profile_visitors')->insert(['user_id' => $host->id, 'visitor_id' => $a->id, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('profile_visitors')->insert(['user_id' => $host->id, 'visitor_id' => $b->id, 'created_at' => now()->subMonths(2), 'updated_at' => now()]);
        $old = DB::table('profile_visitors')->whereIn('user_id', [$host->id])->whereMonth('created_at', now()->month)->whereYear('created_at', now()->year)->count();

        $this->assertSame($old, $this->visits()->countBetween([$host->id], now()->startOfMonth(), now()->endOfMonth()));
        $this->assertSame(1, $old);
    }
}
