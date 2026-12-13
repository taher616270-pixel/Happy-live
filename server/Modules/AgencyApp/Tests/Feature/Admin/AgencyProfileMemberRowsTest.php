<?php

namespace Modules\AgencyApp\Tests\Feature\Admin;

use App\Models\Admin;
use App\Models\User;
use Modules\AgencyApp\Services\Agencies\AgencyProfileMemberRows;
use Modules\AgencyApp\Entities\UserTargetEarning;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Entities\AgencyUserJob;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\Support\FillsRows;
use Tests\Support\WalksPanelPages;
use Tests\TestCase;

/**
 * Panel finish, P2: the agency profile pages (admin and BD) asked the database about nine things per member row (admin-role check,
 * owner check, two media-stat lookups, live hours, two salaries, the avatar) and four per member-target row. Their controllers now
 * hand the view one answer for the whole page (Modules\AgencyApp\Services\Agencies\AgencyProfileMemberRows), and the view only displays it.
 *
 * Pinned here: (1) the page costs the same number of queries for 1 member as for the 10 a page holds, (2) the rows the service
 * returns are exactly what the per-row code returned (so the numbers on screen did not move), (3) the page still shows them.
 */
class AgencyProfileMemberRowsTest extends TestCase
{
    use DatabaseTransactions, FillsRows, WalksPanelPages;

    private int $countryId;

    private int $agencyId;

    private int $ownerId;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('The admin screens need the MySQL schema.');
        }

        Cache::put('host_agency', 1);
        Cache::flush();
        Cache::put('host_agency', 1);

        $admin = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-p2-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA P2', 'type' => 'employee',
            'country_id' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insertOrIgnore(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $admin, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(Admin::find($admin), 'admin');

        $this->countryId = $this->fillRow('countries', ['name' => 'QAP2-' . uniqid(), 'e_name' => 'QAP2-EN-' . uniqid(), 'status' => '1', 'flag' => 'flags/qap2.png']);
        $this->ownerId = $this->fillRow('users', ['country_id' => $this->countryId]);
        $this->agencyId = (int) DB::table('agencies')->insertGetId([
            'name' => 'QAP2-agency', 'app_owner_id' => $this->ownerId, 'type' => 1, 'country_id' => $this->countryId,
            'is_frozen' => 0, 'coins' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** a member with everything the profile rows read: avatar, join, salary with media stats, live time, a target; some are admins */
    private function addMembers(int $n, int $from = 0): array
    {
        $ids = [];
        for ($i = $from; $i < $from + $n; $i++) {
            $id = $this->fillRow('users', ['agency_id' => $this->agencyId, 'country_id' => $this->countryId, 'name' => "QAP2-member-$i"]);
            $ids[] = $id;
            $this->fillRow('profiles', ['user_id' => $id, 'avatar' => "avatars/qap2-$i.png"]);
            DB::table('users_joined_agencies')->insert(['user_id' => $id, 'agency_id' => $this->agencyId, 'type' => 2, 'join_date' => now()->startOfMonth()->addDays($i % 5), 'created_at' => now(), 'updated_at' => now()]);
            // an older salary row (must NOT be the one whose stats show) and the latest
            $this->fillRow('user_target_earnings', ['user_id' => $id, 'user_agency_id' => $this->agencyId, 'earning_usd' => 10, 'cut_amount' => 1, 'extras' => json_encode(['moment' => ['upload' => 'old']]), 'created_at' => now()->subDays(40)]);
            $this->fillRow('user_target_earnings', ['user_id' => $id, 'user_agency_id' => $this->agencyId, 'earning_usd' => 100 + $i + 0.5, 'cut_amount' => 2, 'extras' => json_encode(['moment' => ['upload' => "m$i/9", 'likes' => '1/2', 'comments' => '3/4'], 'reel' => ['upload' => "r$i/9"]]), 'created_at' => now()]);
            $this->fillRow('live_times', ['uid' => $id, 'hours' => 1.5 + $i, 'created_at' => now()]);
            $this->fillRow('monthly_diamond_receives', ['user_id' => $id, 'agency_id' => $this->agencyId, 'month' => now()->month, 'year' => now()->year, 'monthly_diamond_received' => 700 + $i]);
            if ($i % 3 === 0) {
                DB::table('agency_user_jobs')->insert(['user_id' => $id, 'agency_id' => $this->agencyId, 'type' => 'requestManger', 'created_at' => now(), 'updated_at' => now()]);
            }
            $this->fillRow('user_target', ['user_id' => $id, 'agency_id' => $this->agencyId, 'add_month' => now()->month, 'add_year' => now()->year, 'user_diamonds' => 5, 'period_start' => now()->startOfMonth()->toDateString(), 'period_end' => now()->endOfMonth()->toDateString()]);
            // what the other tabs list: a charge the agency sent, a salary row of the agency, a pending join request
            $this->fillRow('charges', ['charger_type' => 'agency', 'charger_id' => $this->agencyId, 'user_type' => 'user', 'user_id' => $id, 'agency_id' => $this->agencyId]);
            $this->fillRow('agency_target_earnings', ['agency_id' => $this->agencyId, 'month' => 1 + $i % 12, 'year' => 2000 + $i]);
            $this->fillRow('agency_join_requests', ['agency_id' => $this->agencyId, 'user_id' => $this->fillRow('users', ['country_id' => $this->countryId]), 'status' => 0]);
            // supporters of this member this month
            $sender = $this->fillRow('users', ['country_id' => $this->countryId, 'name' => "QAP2-fan-$i"]);
            $this->fillRow('gift_logs', ['receiver_id' => $id, 'sender_id' => $sender, 'agency_id' => $this->agencyId, 'giftPrice' => 50 + $i, 'created_at' => now()]);
        }
        DB::table('agencies')->where('id', $this->agencyId)->update(['app_owner_id' => $ids[0] ?? $this->ownerId]);

        return $ids;
    }

    /** @var array<string, string> what repeated on the last page: query shape => where it came from */
    private array $repeatedOnLastPage = [];

    private function queriesFor(string $uri, ?string &$html = null): int
    {
        $this->get($uri)->assertOk();
        $response = $this->perfRun($uri, $count, $shapes);
        $html = $response->getContent();
        $this->repeatedOnLastPage = [];
        foreach (array_filter($shapes, fn (int $times) => $times >= 4) as $shape => $times) {
            $callers = $this->perfCallers[$shape] ?? [];
            arsort($callers);
            $this->repeatedOnLastPage[substr($shape, 0, 90)] = $times . 'x ' . json_encode(array_slice($callers, 0, 4));
        }

        return $count;
    }

    public function test_the_admin_agency_profile_costs_the_same_for_one_member_as_for_a_full_page(): void
    {
        $this->addMembers(1);
        $one = $this->queriesFor("/admin/agencies/profile/{$this->agencyId}", $html1);
        $this->addMembers(9, 1);
        $ten = $this->queriesFor("/admin/agencies/profile/{$this->agencyId}", $html10);

        $this->assertStringContainsString('QAP2-member-9', $html10, 'the page must list the members for this to mean anything');
        $this->assertSame($one, $ten, "the profile asks the database more the more members it lists (1 member: {$one} queries, 10: {$ten}). Repeated: " . json_encode($this->repeatedOnLastPage));
    }

    /** the portals' agency profile (portal_agency_profile), on the country portal: the BD panel's page this measured went with the panel (B4) */
    public function test_a_portal_agency_profile_costs_the_same_for_one_member_as_for_a_full_page(): void
    {
        $manager = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-p2-co-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA P2 CO', 'type' => 'country',
            'country_id' => $this->countryId, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insertOrIgnore(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $manager, 'created_at' => now(), 'updated_at' => now()]);
        $this->app['auth']->forgetGuards();
        $this->actingAs(Admin::find($manager), 'admin');

        $this->addMembers(1);
        $one = $this->queriesFor("/country/agencies/profile/{$this->agencyId}", $html1);
        $this->addMembers(9, 1);
        $ten = $this->queriesFor("/country/agencies/profile/{$this->agencyId}", $html10);

        $this->assertStringContainsString('QAP2-member-9', $html10, 'the page must list the members for this to mean anything');
        $this->assertSame($one, $ten, "the portal profile asks the database more the more members it lists (1 member: {$one} queries, 10: {$ten}). Repeated: " . json_encode($this->repeatedOnLastPage));
    }

    public function test_the_rows_are_exactly_what_the_per_row_code_returned(): void
    {
        $ids = $this->addMembers(6);
        $members = User::query()->whereIn('id', $ids)->get();
        $rows = app(AgencyProfileMemberRows::class)->forMembers($members);

        foreach ($members as $member) {
            $row = $rows[$member->id];
            $this->assertSame(
                AgencyUserJob::where('user_id', $member->id)->where('agency_id', $member->agency_id)->where('type', 'requestManger')->exists(),
                $row['isAdmin'], "admin flag of {$member->id}"
            );
            $this->assertSame(
                \Modules\AgencyApp\Entities\Agency::where('app_owner_id', $member->id)->where('id', $member->agency_id)->exists(),
                $row['isOwner'], "owner flag of {$member->id}"
            );
            $this->assertSame($this->mediaStats($member->id, 'moment', $member->agency_id) ?? [], $row['moment'], "moment stats of {$member->id}");
            $this->assertSame($this->mediaStats($member->id, 'reel', $member->agency_id) ?? [], $row['reel'], "reel stats of {$member->id}");
            $this->assertSame((string) $member->getLiveTimeThisMonth(), (string) $row['liveHours'], "live hours of {$member->id}");
            $this->assertEquals($member->salary_by_latest_join, $row['salaryByLatestJoin'], "salary since the latest join of {$member->id}");
            $this->assertEquals($member->salary_by_agency, $row['salaryByAgency'], "salary of the agency of {$member->id}");
            $this->assertEquals($member->monthly_diamond_received, $row['monthlyDiamonds'], "this month's diamonds of {$member->id}");
        }

        $this->assertTrue($rows[$ids[0]]['isAdmin'], 'the fixture must contain an admin');
        $this->assertTrue($rows[$ids[0]]['isOwner'], 'the fixture must contain the owner');
        $this->assertFalse($rows[$ids[1]]['isAdmin']);
        $this->assertSame('m1/9', $rows[$ids[1]]['moment']['upload'], 'the LATEST salary row supplies the media stats');
    }

    /** the fixture really has the broken shape: the per-row calls the view used to make cost queries per member, the service does not */
    public function test_the_per_row_calls_the_view_used_to_make_grow_with_the_rows_and_the_service_does_not(): void
    {
        $ids = $this->addMembers(8);
        $members = User::query()->whereIn('id', $ids)->get();

        $perRow = 0;
        DB::listen(function () use (&$perRow) {
            $perRow++;
        });
        foreach ($members as $member) {
            AgencyUserJob::where('user_id', $member->id)->where('agency_id', $member->agency_id)->where('type', 'requestManger')->exists();
            \Modules\AgencyApp\Entities\Agency::where('app_owner_id', $member->id)->where('id', $member->agency_id)->exists();
            $this->mediaStats($member->id, 'moment', $member->agency_id);
            $this->mediaStats($member->id, 'reel', $member->agency_id);
            $member->getLiveTimeThisMonth();
            $member->salary_by_latest_join;
        }
        $asked = $perRow;

        $batched = 0;
        DB::listen(function () use (&$batched) {
            $batched++;
        });
        app(AgencyProfileMemberRows::class)->forMembers($members);

        $this->assertGreaterThanOrEqual(8 * 7, $asked, 'the old per-row code must cost several queries a member for this fixture to prove anything');
        $this->assertLessThanOrEqual(12, $batched, 'the service must not cost per member');
    }

    public function test_the_top_supporters_are_the_three_biggest_of_the_month_with_their_sender_loaded(): void
    {
        $ids = $this->addMembers(2);
        $receiver = User::query()->findOrFail($ids[0]);
        foreach ([500, 400, 300, 200] as $price) {
            $sender = $this->fillRow('users', ['country_id' => $this->countryId, 'name' => "QAP2-big-$price"]);
            $this->fillRow('gift_logs', ['receiver_id' => $receiver->id, 'sender_id' => $sender, 'agency_id' => $this->agencyId, 'giftPrice' => $price, 'created_at' => now()]);
        }

        $rows = app(AgencyProfileMemberRows::class)->forTargets(User::query()->whereIn('id', $ids)->get(), now()->month, now()->year);
        $top = $rows[$receiver->id]['topSupporters'];

        $this->assertCount(3, $top);
        $this->assertSame([500, 400, 300], $top->map(fn ($log) => (int) $log->exp)->all());
        $this->assertTrue($top->first()->relationLoaded('sender') && $top->first()->sender->relationLoaded('profile'));
    }

    /**
     * The user profile loads one tab per request, each with its relations eager-loaded; this pins that a tab costs the same for 1 row as for
     * a full page of 10. (A tab that returns 500 or lists none of its rows is a failure of the fixture, not a pass.)
     *
     * @dataProvider profileTabs
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('profileTabs')]
    public function test_a_user_profile_tab_costs_the_same_for_one_row_as_for_a_full_page(string $tab, string $table, string $marker): void
    {
        $user = $this->fillRow('users', ['country_id' => $this->countryId, 'agency_id' => $this->agencyId]);
        $this->fillRow('profiles', ['user_id' => $user]);
        $add = function (int $n, int $from) use ($user, $table, $marker) {
            for ($i = $from; $i < $from + $n; $i++) {
                $row = match ($table) {
                    'user_target_earnings' => ['user_id' => $user, 'user_agency_id' => $this->agencyId, 'earning_usd' => 10 + $i],
                    'users_joined_agencies' => ['user_id' => $user, 'agency_id' => $this->agencyId, 'type' => 2, 'join_date' => now()->subDays($i)],
                    'user_coin_logs' => ['user_id' => $user],
                    'user_badges' => ['user_id' => $user, 'expire' => 0, 'badge_id' => $this->fillRow('badges')],
                    'users_vips' => ['user_id' => $user],
                    'charges' => ['user_id' => $user, 'agency_id' => $this->agencyId],
                    'gift_logs' => ['receiver_id' => $user, 'sender_id' => $user, 'agency_id' => $this->agencyId, 'giftPrice' => 10 + $i],
                    default => ['user_id' => $user],
                };
                $this->fillRow($table, $row);
            }
        };

        $add(1, 0);
        $one = $this->queriesFor("/admin/users/{$user}?tab={$tab}", $html1);
        $add(9, 1);
        $ten = $this->queriesFor("/admin/users/{$user}?tab={$tab}", $html10);

        $this->assertGreaterThan(strlen($html1), strlen($html10) + 1, "tab {$tab} did not list the added rows: the fixture shows nothing");
        $this->assertSame($one, $ten, "tab {$tab} asks the database more the more rows it lists (1 row: {$one} queries, 10: {$ten}). Repeated: " . json_encode($this->repeatedOnLastPage));
    }

    /** @return array<string, array{string, string, string}> */
    public static function profileTabs(): array
    {
        return [
            'earnings' => ['earnings', 'user_target_earnings', ''],
            'user-agency' => ['user-agency', 'users_joined_agencies', ''],
            'user-coins' => ['user-coins', 'user_coin_logs', ''],
            'badges' => ['badges', 'user_badges', ''],
            'vips' => ['vips', 'users_vips', ''],
            'charge' => ['charge', 'charges', ''],
            'gift-log' => ['gift-log', 'gift_logs', ''],
        ];
    }

    /**
     * The charger-agency profile (shippingAgencyProfile): each tab costs the same for 1 row as for a full page.
     *
     * @dataProvider shippingTabs
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('shippingTabs')]
    public function test_a_shipping_agency_profile_tab_costs_the_same_for_one_row_as_for_a_full_page(string $tab): void
    {
        $shipping = (int) DB::table('agencies')->insertGetId([
            'name' => 'QAP2-shipping', 'app_owner_id' => $this->fillRow('users', ['country_id' => $this->countryId]), 'type' => 2,
            'country_id' => $this->countryId, 'is_frozen' => 0, 'coins' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $add = function (int $n) use ($shipping, $tab) {
            for ($i = 0; $i < $n; $i++) {
                $user = $this->fillRow('users', ['country_id' => $this->countryId]);
                $this->fillRow('profiles', ['user_id' => $user]);
                match ($tab) {
                    'charges' => $this->fillRow('charges', ['charger_type' => 'agency', 'charger_id' => $shipping, 'user_type' => 'user', 'user_id' => $user]),
                    'resived' => $this->fillRow('charges', ['charger_type' => 'user', 'charger_id' => $user, 'user_type' => 'agency', 'user_id' => $shipping]),
                    'coinsLog' => $this->fillRow('coin_logs', ['user_id' => $shipping, 'user_type' => 'shipping_agency']),
                };
            }
        };

        $add(1);
        $one = $this->queriesFor("/admin/shipping-agencies/profile/{$shipping}?tab={$tab}", $html1);
        $add(9);
        Cache::forget("agency_{$shipping}_v2");
        $ten = $this->queriesFor("/admin/shipping-agencies/profile/{$shipping}?tab={$tab}", $html10);

        $this->assertGreaterThan(strlen($html1), strlen($html10) + 1, "tab {$tab} did not list the added rows: the fixture shows nothing");
        $this->assertSame($one, $ten, "shipping tab {$tab} asks the database more the more rows it lists (1 row: {$one} queries, 10: {$ten}). Repeated: " . json_encode($this->repeatedOnLastPage));
    }

    /** @return array<string, array{string}> */
    public static function shippingTabs(): array
    {
        return ['charges' => ['charges'], 'resived' => ['resived'], 'coinsLog' => ['coinsLog']];
    }

    /**
     * The one-user-at-a-time read the member rows replaced (it was ChargePartyPresenter::getUserMediaStats, which nothing but this
     * test still called): the oracle the batched service is compared against.
     */
    private function mediaStats($userId, $type, $agencyId)
    {
        if (! in_array($type, ['moment', 'reel'])) {
            return null;
        }

        $record = UserTargetEarning::where('user_agency_id', $agencyId)->where('user_id', $userId)->latest()->first();

        if (! $record || empty($record->extras)) {
            return null;
        }

        $extras = (is_string($record->extras) ? json_decode($record->extras, true) : $record->extras);

        return $extras[$type] ?? null;
    }
}
