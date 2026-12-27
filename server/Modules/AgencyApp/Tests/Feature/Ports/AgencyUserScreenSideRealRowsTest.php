<?php

namespace Modules\AgencyApp\Tests\Feature\Ports;

use App\Admin\Support\ProfileTabData;
use App\Models\Admin;
use App\Models\User;
use Modules\AgencyApp\Support\AgencyDirectories;
use App\Support\OfficialMessageAudiences;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Services\EloquentAgencyDirectory;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * W6 U4 / #1283, agencies side of the users screens: what the REAL AgencyAppServiceProvider (no flush, no fake) gives the base for
 * the BD-removal action, the AgencyDirectory behind the user pickers (AgencyUserSearch, BdUserSearch), the profile's earnings / agency-join-log
 * tabs and the official-message pickers -- over real rows, each against what the base used to do itself before the move.
 */
class AgencyUserScreenSideRealRowsTest extends TestCase
{
    use ProvisionsAdminRbac, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
    }

    // ---------------------------------------------------------------- helpers

    private function agency(array $over = []): int
    {
        return DB::table('agencies')->insertGetId(array_merge([
            'type' => 1, 'status' => 1, 'owner_id' => 0, 'name' => 'W6U4-' . uniqid(), 'created_at' => now(), 'updated_at' => now(),
        ], $over));
    }

    private function bd(array $over = []): int
    {
        return (int) DB::table('admin_users')->insertGetId(array_merge([
            'email' => 'w6u4-bd-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'BD', 'type' => 'bd',
            'created_at' => now(), 'updated_at' => now(),
        ], $over));
    }

    private function employeeWith(array $slugs): Admin
    {
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'w6u4-emp-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'emp', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleSlug = 'w6u4-' . uniqid();
        $roleId = $this->adminRoleId($roleSlug, ['name' => $roleSlug]);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($slugs as $slug) {
            $permissionId = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?: DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->updateOrInsert(['role_id' => $roleId, 'permission_id' => $permissionId], ['created_at' => now(), 'updated_at' => now()]);
        }
        Admin::flushAllCachedPermissions();

        return Admin::findOrFail($id);
    }

    private function country(): int
    {
        return (int) DB::table('countries')->insertGetId(['name' => 'W6U4-C-' . uniqid(), 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function repo(): object
    {
        // the pickers of UserSearchRepository (until 4853912b8a): the BD one is the bd add-on's, the agency ones the agencies feature's
        return new class { public function __call($m, $a) { foreach ([\Modules\Bd\Services\BdUserSearch::class, \Modules\AgencyApp\Services\AgencyUserSearch::class] as $c) { if (method_exists($c, $m)) { return app($c)->$m(...$a); } } throw new \BadMethodCallException($m); } };
    }

    private function names($page): array
    {
        return collect($page->items())->map(fn ($r) => $r->name)->all();
    }

    private function ids($page): array
    {
        return collect($page->items())->map(fn ($r) => (int) $r->id)->all();
    }

    // ---------------------------------------------------------------- the registrations are the agencies'

    public function test_the_agencies_feature_registers_everything_the_users_screens_ask_for(): void
    {
        $this->assertInstanceOf(EloquentAgencyDirectory::class, AgencyDirectories::current());
        $this->assertSame('agencies', ProfileTabData::registered()['earnings'] ?? null);
        $this->assertSame('agencies', ProfileTabData::registered()['user-agency'] ?? null);
        $this->assertSame(\Modules\AgencyApp\Selectables\Agencies::class, OfficialMessageAudiences::selector('agency'));
        $this->assertSame(\Modules\Bd\Selectables\Bds::class, OfficialMessageAudiences::selector('bds'));
        $this->assertSame(\Modules\PaymentGateways\Selectables\ShippingAgencies::class, OfficialMessageAudiences::selector('shipping_agency'));
    }

    // ---------------------------------------------------------------- UserBdController::removeBD

    public function test_removing_a_bd_unlinks_the_account_and_clears_the_flag(): void
    {
        $user = User::factory()->create(['is_bd' => 1]);
        $bd = $this->bd(['app_id' => $user->id]);
        $other = $this->bd(['app_id' => User::factory()->create()->id]);

        $this->actingAs($this->employeeWith(['edit-users']), 'admin')
            ->post('/admin/users/removeBd/' . $user->id)->assertRedirect();

        $this->assertNull(DB::table('admin_users')->where('id', $bd)->value('app_id'), 'NULL, not 0: app_id is unique');
        $this->assertNotNull(DB::table('admin_users')->where('id', $other)->value('app_id'), 'another BD is not touched');
        $this->assertSame(0, (int) User::find($user->id)->is_bd);
    }

    public function test_a_platform_administrator_may_remove_a_bd_too(): void
    {
        $user = User::factory()->create(['is_bd' => 1]);
        $bd = $this->bd(['app_id' => $user->id]);

        $this->actingAs($this->employeeWith(['*']), 'admin')->post('/admin/users/removeBd/' . $user->id)->assertRedirect();

        $this->assertNull(DB::table('admin_users')->where('id', $bd)->value('app_id'));
    }

    public function test_an_unrelated_grant_is_refused_and_nothing_changes(): void
    {
        $user = User::factory()->create(['is_bd' => 1]);
        $bd = $this->bd(['app_id' => $user->id]);

        $this->actingAs($this->employeeWith(['edit-rooms']), 'admin')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
            ->post('/admin/users/removeBd/' . $user->id)->assertStatus(403);

        $this->assertSame($user->id, (int) DB::table('admin_users')->where('id', $bd)->value('app_id'));
        $this->assertSame(1, (int) User::find($user->id)->is_bd);
    }

    public function test_an_unknown_user_is_a_404_after_the_unlink_as_before(): void
    {
        $bd = $this->bd(['app_id' => 987654321]);

        $this->actingAs($this->employeeWith(['edit-users']), 'admin')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
            ->post('/admin/users/removeBd/987654321')->assertStatus(404);

        $this->assertNull(DB::table('admin_users')->where('id', $bd)->value('app_id'), 'the unlink ran before the lookup, as the old controller did');
    }

    // ---------------------------------------------------------------- AgencyDirectory::ownsAgency

    public function test_owning_a_host_agency_is_owning_an_agency_and_a_shipping_agency_is_not(): void
    {
        $host = User::factory()->create();
        $ship = User::factory()->create();
        $none = User::factory()->create();
        $this->agency(['app_owner_id' => $host->id]);
        $this->agency(['type' => 2, 'app_owner_id' => $ship->id]);

        $dir = AgencyDirectories::current();

        $this->assertTrue($dir->ownsAgency($host->id));
        $this->assertFalse($dir->ownsAgency($ship->id), 'the host-agency scope applies, as Agency::where(app_owner_id) always did');
        $this->assertFalse($dir->ownsAgency($none->id));
    }

    // ---------------------------------------------------------------- the pickers

    public function test_the_host_agency_picker_labels_searches_orders_and_pages(): void
    {
        $a = $this->agency(['name' => 'Zeta W6U4P']);
        $b = $this->agency(['name' => 'Alpha W6U4P']);
        $c = $this->agency(['name' => 'Other thing']);
        $ship = $this->agency(['type' => 2, 'name' => 'Ship W6U4P']);

        $page = $this->repo()->searchInHostAgency('W6U4P', 1, 10);

        $this->assertSame([$a, $b], $this->ids($page), 'by id, only host agencies matching the name');
        $this->assertSame('page', $page->getPageName(), 'the pickers page under ?page= as the API pages them');
        $this->assertSame(['Zeta W6U4P - ' . $a, 'Alpha W6U4P - ' . $b], $this->names($page));
        $this->assertSame([$c], $this->ids($this->repo()->searchInHostAgency((string) $c, 1, 10)), 'the id is searchable too');
        $this->assertNotContains($ship, $this->ids($this->repo()->searchInHostAgency('W6U4P', 1, 50)));

        $second = $this->repo()->searchInHostAgency('W6U4P', 2, 1);
        $this->assertSame([$b], $this->ids($second));
        $this->assertSame(2, $second->total());
    }

    public function test_the_shipping_agency_picker_filters_by_country_only_when_asked(): void
    {
        [$eg, $sa, $none] = [$this->country(), $this->country(), $this->country()];
        $inEg = $this->agency(['type' => 2, 'name' => 'Ship-EG W6U4S', 'country_id' => $eg]);
        $inSa = $this->agency(['type' => 2, 'name' => 'Ship-SA W6U4S', 'country_id' => $sa]);
        $host = $this->agency(['name' => 'Host W6U4S']);

        $this->assertSame([$inEg, $inSa], $this->ids($this->repo()->searchInAgency('W6U4S', 1, 10)), 'shipping agencies only, any country');
        $this->assertSame('page', $this->repo()->searchInAgency('W6U4S', 1, 10)->getPageName());
        $this->assertSame(['Ship-EG W6U4S - ' . $inEg], $this->names($this->repo()->countryAgencies('W6U4S', 1, 10, [$eg])));
        $this->assertSame([$inEg, $inSa], $this->ids($this->repo()->countryAgencies('W6U4S', 1, 10, [])), 'an empty list is no country limit');
        $this->assertSame([], $this->ids($this->repo()->countryAgencies('W6U4S', 1, 10, [$none])));
        $this->assertNotContains($host, $this->ids($this->repo()->searchInAgency('W6U4S', 1, 10)));
    }

    /** the label of a BD with no app user is the account's name (AccountName: the name, else the e-mail) and the id; it is found by id or by name (owner 11-16) */
    public function test_the_bd_picker_labels_with_the_account_name_and_id_and_searches_by_id_or_name(): void
    {
        $withName = $this->bd(['name' => 'w6u4-named']);
        $mailOnly = $this->bd(['name' => '', 'email' => 'w6u4-mail-' . uniqid()]);
        $noName = $this->bd(['name' => '', 'email' => '']);

        $this->assertSame('page', $this->repo()->user_bd2((string) $withName, 1, 10)->getPageName());
        // two BDs whose ids share a prefix: both match it, smallest id first
        $base = random_int(800000, 899999) * 10;
        $near = $this->bd(['id' => $base + 1]);
        $nearer = $this->bd(['id' => $base + 2]);
        $prefix = substr((string) $base, 0, -1); // three characters or more: a LIKE, not an exact match (IdSearch::MIN_LIKE_LENGTH)
        $found = array_values(array_intersect($this->ids($this->repo()->user_bd2($prefix, 1, 100)), [$near, $nearer]));
        $this->assertSame([$near, $nearer], $found, 'ordered by id ascending');

        $labels = $this->names($this->repo()->user_bd2((string) $withName, 1, 10));
        $this->assertSame(['w6u4-named - ' . $withName], $labels);

        $mail = (string) DB::table('admin_users')->where('id', $mailOnly)->value('email');
        $this->assertSame([$mail . ' - ' . $mailOnly], $this->names($this->repo()->user_bd2((string) $mailOnly, 1, 10)), 'a BD without a name reads as its e-mail');
        $this->assertSame([' - ' . $noName], $this->names($this->repo()->user_bd2((string) $noName, 1, 10)), 'a BD with neither reads as an empty name');
        $this->assertContains($withName, $this->ids($this->repo()->user_bd2('w6u4-named', 1, 100)), 'the BD picker finds a BD by its name too (owner 11-16)');
    }

    public function test_the_bd_picker_limited_to_a_region_countries(): void
    {
        [$cEg, $cSa] = [$this->country(), $this->country()];
        $eg = $this->bd(['country_id' => $cEg]);
        $sa = $this->bd(['country_id' => $cSa]);
        $dir = AgencyDirectories::current();

        $this->assertSame([$eg], $this->ids($dir->bdsInCountries([$cEg], (string) $eg, 1, 10)));
        $this->assertSame('page', $dir->bdsInCountries([$cEg], (string) $eg, 1, 10)->getPageName());
        $this->assertSame([], $this->ids($dir->bdsInCountries([$cEg], (string) $sa, 1, 10)), 'a BD of another country is not offered');
        $this->assertSame([$sa], $this->ids($dir->bdsInCountries([$cEg, $cSa], (string) $sa, 1, 10)), 'a list of countries admits each of them');
    }

    // ---------------------------------------------------------------- the profile tabs

    private function earning(int $userId, int $year, int $month, int $agencyId): int
    {
        return DB::table('user_target_earnings')->insertGetId([
            'user_id' => $userId, 'user_agency_id' => $agencyId, 'year' => $year, 'month' => $month, 'is_finished' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_the_earnings_tab_lists_the_users_rows_newest_first_filtered_and_paged_by_earnings_page(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $agency = $this->agency(['name' => 'W6U4-Tab']);
        $ids = [];
        foreach (range(1, 12) as $i) {
            $ids[] = $this->earning($user->id, 2025, ($i % 12) + 1, $agency);
        }
        $this->earning($other->id, 2025, 1, $agency);
        $odd = $this->earning($user->id, 2024, 6, $agency);

        $all = ProfileTabData::load('earnings', $user, new Request())['targetEarnings'];
        $this->assertSame(13, $all->total(), 'this user\'s rows only');
        $this->assertSame($odd, $all->items()[0]->id, 'newest id first');
        $this->assertCount(10, $all->items());
        $this->assertSame('earnings_page', $all->getPageName());
        $this->assertSame('W6U4-Tab', $all->items()[0]->agency->name);
        $this->assertTrue($all->items()[0]->relationLoaded('agency'), 'the agency card is eager loaded for the 10 rows (no query per row)');
        $this->assertSame(['id', 'name'], array_keys($all->items()[0]->agency->getAttributes()), 'only the columns the tab draws');

        $this->assertSame(1, ProfileTabData::load('earnings', $user, new Request(['year' => 2024]))['targetEarnings']->total());
        $this->assertSame(1, ProfileTabData::load('earnings', $user, new Request(['year' => 2025, 'month' => 12]))['targetEarnings']->total());
        $this->assertSame(0, ProfileTabData::load('earnings', $user, new Request(['year' => 1999]))['targetEarnings']->total());

        request()->merge(['earnings_page' => 2]);
        $page2 = ProfileTabData::load('earnings', $user, new Request())['targetEarnings'];
        $this->assertCount(3, $page2->items());
    }

    public function test_the_agency_join_log_tab_lists_stays_with_their_cards_and_filters_by_join_day(): void
    {
        $user = User::factory()->create();
        $admin = User::factory()->create();
        $agency = $this->agency(['name' => 'W6U4-Join']);
        $stay = fn (string $date, array $over = []) => DB::table('users_joined_agencies')->insertGetId(array_merge([
            'user_id' => $user->id, 'agency_id' => $agency, 'type' => 2, 'join_date' => $date, 'created_at' => now(), 'updated_at' => now(),
        ], $over));
        $first = $stay('2026-01-05 10:00:00');
        $second = $stay('2026-02-07 23:59:00', ['kicked_by_app' => $admin->id, 'leave_date' => '2026-03-01 00:00:00', 'status' => 'kick off']);
        DB::table('users_joined_agencies')->insert(['user_id' => User::factory()->create()->id, 'agency_id' => $agency, 'type' => 2, 'join_date' => '2026-01-05 10:00:00']);

        $rows = ProfileTabData::load('user-agency', $user, new Request())['userJoinAgencies'];

        $this->assertSame([$second, $first], collect($rows->items())->pluck('id')->all(), 'this user only, newest first');
        $this->assertSame('user_agency_page', $rows->getPageName());
        $this->assertSame('W6U4-Join', $rows->items()[0]->agency->name);
        foreach (['agency', 'kickedByApp', 'kickedByAdmin'] as $relation) {
            $this->assertTrue($rows->items()[0]->relationLoaded($relation), $relation . ' is eager loaded');
        }
        $this->assertSame(['id', 'name', 'type'], array_keys($rows->items()[0]->agency->getAttributes()));
        $this->assertSame($admin->id, $rows->items()[0]->kickedByApp->id);
        $this->assertNull($rows->items()[1]->kickedByApp);

        $byDay = ProfileTabData::load('user-agency', $user, new Request(['join_date' => '2026-02-07']))['userJoinAgencies'];
        $this->assertSame([$second], collect($byDay->items())->pluck('id')->all(), 'the whole day matches, whatever the time');
    }
}
