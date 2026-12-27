<?php

namespace Modules\AgencyApp\Tests\Feature\Ports;

use App\Models\User;
use Modules\AgencyApp\Entities\UserTargetEarning;
use Modules\AgencyApp\Support\Agencies\AgencyMembership;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Services\EloquentAgencyMembership;
use Tests\TestCase;

/**
 * W6 U2 / agencies side of AgencyMembership and the live-time / agency-list FeatureCalls: the REAL AgencyAppServiceProvider
 * (no flush, no fake port) over real rows, against what UserHandling / UserCommon / FilterTrait did before the move.
 * The expectations are written from the old bodies, not from the new code.
 */
class AgencyMembershipRealRowsTest extends TestCase
{
    use DatabaseTransactions;

    private const NOT_REGISTERED = 'NOT-REGISTERED';

    private function agency(array $over = []): int
    {
        return DB::table('agencies')->insertGetId(array_merge([
            'type' => 1, 'owner_id' => 0, 'app_owner_id' => null, 'status' => 1,
            'name' => 'W6U2-' . uniqid(), 'created_at' => now(), 'updated_at' => now(),
        ], $over));
    }

    private function salaryRow(int $userId, int $agencyId, array $over = []): int
    {
        return DB::table('user_target_earnings')->insertGetId(array_merge([
            'user_id' => $userId, 'user_agency_id' => $agencyId, 'month' => now()->month, 'year' => now()->year,
            'is_finished' => 0, 'created_at' => now(), 'updated_at' => now(),
        ], $over));
    }

    private function row(int $id): object
    {
        return DB::table('user_target_earnings')->where('id', $id)->first();
    }

    private function host(int $agencyId): User
    {
        return User::factory()->create(['agency_id' => $agencyId, 'is_host' => 1, 'type_user' => 2, 'monthly_days' => 9]);
    }

    // ---------------------------------------------------------------- the port is the agencies' own

    public function test_the_agencies_feature_binds_the_real_membership(): void
    {
        $this->assertInstanceOf(EloquentAgencyMembership::class, app(AgencyMembership::class));
    }

    // ---------------------------------------------------------------- changeUserAgency

    public function test_changing_agency_closes_only_the_open_row_of_the_old_agency_this_month(): void
    {
        $new = $this->agency(); // created first: a query that forgets the agency condition meets the new agency's row first
        $old = $this->agency();
        $user = $this->host($old);

        // the rows that must NOT be picked come first (lower ids), so a query that forgets a condition picks one of them
        $otherAgency = $this->salaryRow($user->id, $new);
        $lastMonth = $this->salaryRow($user->id, $old, ['month' => now()->subMonthNoOverflow()->month, 'year' => now()->subMonthNoOverflow()->year]);
        $finished = $this->salaryRow($user->id, $old, ['is_finished' => 1, 'closed_by' => 'x', 'period_start' => now()->subDay()->toDateString()]);
        $open = $this->salaryRow($user->id, $old, ['period_start' => now()->toDateString()]);
        $someoneElse = $this->salaryRow(User::factory()->create()->id, $old);

        app(\Modules\AgencyApp\Support\Agencies\AgencyMembership::class)->changeUserAgency($user, $new, 3);

        $this->assertSame(1, (int) $this->row($open)->is_finished);
        $this->assertSame(UserTargetEarning::CLOSED_BY_TRANSFERRED, $this->row($open)->closed_by);
        $this->assertSame(0, (int) $this->row($otherAgency)->is_finished, 'the new agency row is not touched');
        $this->assertSame(0, (int) $this->row($lastMonth)->is_finished, 'only this month');
        $this->assertSame('x', $this->row($finished)->closed_by, 'a finished row is not re-closed');
        $this->assertSame(0, (int) $this->row($someoneElse)->is_finished, 'another user\'s row is not touched');

        $fresh = User::find($user->id);
        $this->assertSame($new, (int) $fresh->agency_id);
        // the type passed is not written: the label follows his roles (a host), agencies 1.7.66
        $this->assertSame(1, (int) $fresh->type_user);
    }

    public function test_a_user_without_an_agency_closes_nothing_and_a_null_type_keeps_the_type(): void
    {
        $user = User::factory()->create(['agency_id' => 0, 'type_user' => 5]);
        $stray = $this->salaryRow($user->id, 0);
        $new = $this->agency();

        app(\Modules\AgencyApp\Support\Agencies\AgencyMembership::class)->changeUserAgency($user, $new);

        $this->assertSame(0, (int) $this->row($stray)->is_finished, 'agency 0 is no agency: no row is closed');
        $this->assertSame(5, (int) User::find($user->id)->type_user, 'no new type given: the type stays');
        $this->assertSame($new, (int) User::find($user->id)->agency_id);

        $user2 = $this->host($new);
        app(\Modules\AgencyApp\Support\Agencies\AgencyMembership::class)->changeUserAgency($user2, null);
        $this->assertSame(0, (int) User::find($user2->id)->agency_id, 'null leaves the agency');
    }

    // ---------------------------------------------------------------- kickUserFromAgency

    public function test_kicking_a_user_closes_the_salary_the_gifts_the_jobs_the_membership_and_resets_him(): void
    {
        $admin = User::factory()->create();
        $this->actingAs($admin);
        $other = $this->agency();
        $agency = $this->agency();
        $user = $this->host($agency);
        $bystander = $this->host($agency);

        $decoys = [
            $this->salaryRow($user->id, $other),
            $this->salaryRow($user->id, $agency, ['month' => now()->subMonthNoOverflow()->month, 'year' => now()->subMonthNoOverflow()->year]),
            $this->salaryRow($user->id, $agency, ['is_finished' => 1, 'closed_by' => 'x', 'period_start' => now()->subDay()->toDateString()]),
        ];
        $salary = $this->salaryRow($user->id, $agency, ['period_start' => now()->toDateString()]);
        $bystanderSalary = $this->salaryRow($bystander->id, $agency);

        $gift = fn (int $receiver, int $agencyId) => DB::table('gift_logs')->insertGetId(['giftId' => 1, 'giftName' => 'QA-AMR', 'roomowner_id' => 1, 'giftNum' => 1, 'giftPrice' => 10, 'sender_id' => 1, 'receiver_id' => $receiver, 'agency_id' => $agencyId, 'is_finished' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $g1 = $gift($user->id, $agency);
        $g2 = $gift($user->id, $other);
        $g3 = $gift($bystander->id, $agency);

        $job = fn (int $uid, int $agencyId) => DB::table('agency_user_jobs')->insertGetId(['user_id' => $uid, 'agency_id' => $agencyId, 'type' => 'x', 'created_at' => now(), 'updated_at' => now()]);
        $j1 = $job($user->id, $agency);
        $j2 = $job($user->id, $other);
        $j3 = $job($bystander->id, $agency);

        $joined = fn (int $uid, int $agencyId, int $type, ?string $left = null) => DB::table('users_joined_agencies')->insertGetId([
            'user_id' => $uid, 'agency_id' => $agencyId, 'type' => $type, 'join_date' => now(), 'leave_date' => $left, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $m4 = $joined($user->id, $agency, 2, '2026-01-01 00:00:00'); // an old, already ended stay (lower id: a query that forgets the open condition picks it)
        $m2 = $joined($user->id, $agency, 1);
        $m3 = $joined($user->id, $other, 2);
        $m1 = $joined($user->id, $agency, 2);

        Cache::put('agency_' . $agency . '_v2', 'warm', 60);

        app(\Modules\AgencyApp\Support\Agencies\AgencyMembership::class)->kickUserFromAgency($user);

        $this->assertSame(1, (int) $this->row($salary)->is_finished);
        $this->assertSame(0, (int) $this->row($bystanderSalary)->is_finished);
        $this->assertSame([0, 0, 1], array_map(fn ($id) => (int) $this->row($id)->is_finished, $decoys), 'the other agency and the older month stay open, the finished one stays finished');
        $this->assertSame('x', $this->row($decoys[2])->closed_by);
        $this->assertSame([1, 0, 0], array_map(fn ($id) => (int) DB::table('gift_logs')->where('id', $id)->value('is_finished'), [$g1, $g2, $g3]));
        $this->assertSame([0, 1, 1], array_map(fn ($id) => (int) DB::table('agency_user_jobs')->where('id', $id)->exists(), [$j1, $j2, $j3]));

        $stay = DB::table('users_joined_agencies')->where('id', $m1)->first();
        $this->assertNotNull($stay->leave_date);
        $this->assertSame('kick off', $stay->status);
        $this->assertSame($admin->id, (int) $stay->kicked_by_admin, 'kicked from the panel (isApp = 0)');
        $this->assertNull($stay->kicked_by_app);
        $this->assertNull(DB::table('users_joined_agencies')->where('id', $m2)->value('leave_date'), 'another membership type is not ended');
        $this->assertNull(DB::table('users_joined_agencies')->where('id', $m3)->value('leave_date'), 'another agency is not ended');
        $this->assertSame('2026-01-01 00:00:00', DB::table('users_joined_agencies')->where('id', $m4)->value('leave_date'), 'an ended stay is not ended again');

        $fresh = User::find($user->id);
        $this->assertSame([0, 0, 0, 0], [(int) $fresh->is_host, (int) $fresh->agency_id, (int) $fresh->type_user, (int) $fresh->monthly_days]);
        $this->assertSame([0, 0], [(int) $user->agency_id, (int) $user->is_host], 'the caller\'s model is reset too (passed by reference)');
        $this->assertFalse(Cache::has('agency_' . $agency . '_v2'), 'the agency cache is forgotten');
        $this->assertSame($agency, (int) User::find($bystander->id)->agency_id, 'the bystander stays');
    }

    /** the agency the caller names is the one closed; the host must still be in it (read under his lock: a stale copy is refused, MariamLeaveAttackTest) */
    public function test_a_kick_from_the_app_is_marked_kicked_by_app_and_closes_the_named_agency(): void
    {
        $actor = User::factory()->create();
        $this->actingAs($actor);
        $agency = $this->agency();
        $user = $this->host($agency);
        $salary = $this->salaryRow($user->id, $agency);
        $stay = DB::table('users_joined_agencies')->insertGetId([
            'user_id' => $user->id, 'agency_id' => $agency, 'type' => 2, 'join_date' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        app(\Modules\AgencyApp\Support\Agencies\AgencyMembership::class)->kickUserFromAgency($user, 1, $agency);

        $row = DB::table('users_joined_agencies')->where('id', $stay)->first();
        $this->assertSame($actor->id, (int) $row->kicked_by_app);
        $this->assertNull($row->kicked_by_admin);
        $this->assertSame(1, (int) $this->row($salary)->is_finished, 'the agency named by the caller is the one closed');
    }

    // ---------------------------------------------------------------- kickOfAllUsersFromAgency

    public function test_kicking_everyone_resets_the_members_and_drops_the_agency_target_earnings_only_of_that_agency(): void
    {
        $agencyModel = \Modules\AgencyApp\Entities\Agency::find($this->agency());
        $otherId = $this->agency();
        $a = $this->host($agencyModel->id);
        $b = $this->host($agencyModel->id);
        $c = $this->host($otherId);
        $sa = $this->salaryRow($a->id, $agencyModel->id);

        $earning = fn (int $agencyId) => DB::table('agency_target_earnings')->insertGetId(['agency_id' => $agencyId, 'month' => 1, 'year' => 2026, 'created_at' => now(), 'updated_at' => now()]);
        $e1 = $earning($agencyModel->id);
        $e2 = $earning($otherId);

        app(\Modules\AgencyApp\Support\Agencies\AgencyMembership::class)->kickOfAllUsersFromAgency($agencyModel);

        $this->assertSame([0, 0], [(int) User::find($a->id)->agency_id, (int) User::find($b->id)->agency_id]);
        $this->assertSame($otherId, (int) User::find($c->id)->agency_id);
        $this->assertSame(1, (int) $this->row($sa)->is_finished);
        $this->assertFalse(DB::table('agency_target_earnings')->where('id', $e1)->exists());
        $this->assertTrue(DB::table('agency_target_earnings')->where('id', $e2)->exists());
    }

    public function test_kicking_an_empty_agency_does_nothing_at_all(): void
    {
        $agencyModel = \Modules\AgencyApp\Entities\Agency::find($this->agency());
        $e = DB::table('agency_target_earnings')->insertGetId(['agency_id' => $agencyModel->id, 'month' => 1, 'year' => 2026, 'created_at' => now(), 'updated_at' => now()]);

        app(\Modules\AgencyApp\Support\Agencies\AgencyMembership::class)->kickOfAllUsersFromAgency($agencyModel);

        $this->assertTrue(DB::table('agency_target_earnings')->where('id', $e)->exists(), 'no members: the early return leaves the earnings as they were');
    }

    // ---------------------------------------------------------------- owners

    public function test_agency_owner_is_the_panel_owner_or_the_app_owner(): void
    {
        $panelOwner = User::factory()->create();
        $appOwner = User::factory()->create();
        $stranger = User::factory()->create();
        $this->agency(['owner_id' => $panelOwner->id, 'app_owner_id' => $appOwner->id]);

        $this->assertTrue(app(\Modules\AgencyApp\Support\Agencies\AgencyMembership::class)->isOwnerOfAgency($panelOwner));
        $this->assertTrue(app(\Modules\AgencyApp\Support\Agencies\AgencyMembership::class)->isOwnerOfAgency($appOwner));
        $this->assertFalse(app(\Modules\AgencyApp\Support\Agencies\AgencyMembership::class)->isOwnerOfAgency($stranger));
    }

    // ---------------------------------------------------------------- filters / owners / rate

    public function test_the_agency_filters_list_active_agencies_with_the_old_labels(): void
    {
        $owner = User::factory()->create();
        $withOwner = $this->agency(['name' => 'W6U2-Owned', 'app_owner_id' => $owner->id]);
        $noOwner = $this->agency(['name' => 'W6U2-Ownerless', 'app_owner_id' => null]);
        $closed = $this->agency(['name' => 'W6U2-Closed', 'status' => 0]);

        $plain = \Modules\AgencyApp\Support\AgencyFilterOptions::plain();
        $this->assertSame('no agency', $plain[0]);
        $this->assertSame('id:' . $withOwner . '  name:W6U2-Owned', $plain[$withOwner]);
        $this->assertArrayHasKey($noOwner, $plain);
        $this->assertArrayNotHasKey($closed, $plain, 'only status 1');

        $with = \Modules\AgencyApp\Support\AgencyFilterOptions::withOwner();
        $this->assertSame('no agency', $with[0]);
        $this->assertSame('W6U2-Owned - ' . $withOwner . ' - ' . $owner->uid, $with[$withOwner]);
        $this->assertSame('W6U2-Ownerless - ' . $noOwner . ' - ', $with[$noOwner], 'a vacant seat reads as an empty uid');
        $this->assertArrayNotHasKey($closed, $with);
    }

    public function test_the_app_owner_filter_lists_the_owners_of_active_agencies(): void
    {
        $active = User::factory()->create();
        $closedOwner = User::factory()->create();
        $this->agency(['app_owner_id' => $active->id]);
        $this->agency(['app_owner_id' => $closedOwner->id, 'status' => 0]);

        $owners = FeatureCalls::call('agency.active_app_owner_ids', self::NOT_REGISTERED)->all();

        $this->assertContains($active->id, $owners);
        $this->assertNotContains($closedOwner->id, $owners);
    }

    /** owner 11-11: one price - the app's diamonds-of-$1 is the coin's price, whatever the old target rate holds (Salim 11-18) */
    public function test_the_app_is_given_the_coin_price_as_the_diamonds_of_a_dollar(): void
    {
        $this->app->instance('meow.target_rate.resolved', 412.5);
        $this->app->instance(\App\Contracts\CoinRate::class, new class implements \App\Contracts\CoinRate {
            public function current(): int
            {
                return 8000;
            }
        });

        $this->assertSame(8000.0, \App\Support\UserPayload::value(null, 'target_diamonds_per_usd', null, self::NOT_REGISTERED), 'the coin price, not the old target rate');

        // no coin price set: the old rate answers, so an installed app is never given nothing
        $this->app->instance(\App\Contracts\CoinRate::class, new class implements \App\Contracts\CoinRate {
            public function current(): int
            {
                throw new \App\Exceptions\CoinRateUnavailable('no price');
            }
        });
        $this->assertSame(412.5, \App\Support\UserPayload::value(null, 'target_diamonds_per_usd', null, self::NOT_REGISTERED));
    }
}
