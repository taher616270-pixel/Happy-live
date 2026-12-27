<?php

namespace Modules\AgencyApp\Tests\Feature\Ports;

use App\Admin\Support\AdminNotificationPortal;
use App\Admin\Support\NotificationPortals;
use App\Admin\Support\ProfileTabData;
use Modules\AgencyApp\Contracts\AgencyDirectory;
use App\Models\Admin;
use App\Models\User;
use Modules\AgencyApp\Support\AgencyDirectories;
use App\Support\OfficialMessageAudiences;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Pagination\LengthAwarePaginator as Page;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * U4: what the base user screens and pickers ask of the agencies / achievements / store features goes through ports now
 * (AgencyDirectory, ProfileTabData, the OfficialMessageAudiences selector), so with no such feature the base still
 * works and answers "nothing".
 */
class UserScreenPortsU4Test extends TestCase
{
    use ProvisionsAdminRbac, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        // the application boot registered the real features' answers: these tests are about the base with and without them
        AgencyDirectories::flush();
    }

    protected function tearDown(): void
    {
        AgencyDirectories::flush();
        ProfileTabData::flush();
        parent::tearDown();
    }

    private function recording(): AgencyDirectory
    {
        return new class implements AgencyDirectory {
            public array $calls = [];

            private function page(): LengthAwarePaginator
            {
                return new Page([['name' => 'x - 1', 'id' => 1]], 1, 10, 1);
            }

            public function liveType(int $agencyId): ?int { $this->calls[] = ['liveType', $agencyId]; return null; }
            public function ownsChargeAgency(int $userId): bool { $this->calls[] = ['ownsCharge', $userId]; return false; }
            public function ownsAgency(int $userId): bool { $this->calls[] = ['owns', $userId]; return $userId === 7; }
            public function bds(string|int|null $key, int $page, int $perPage): LengthAwarePaginator { $this->calls[] = ['bds', $key, $page, $perPage]; return $this->page(); }
            public function bdsInCountries(array $countryIds, string|int|null $key, int $page, int $perPage): LengthAwarePaginator { $this->calls[] = ['bdsIn', $countryIds, $key, $page, $perPage]; return $this->page(); }
            public function shippingAgencies(string|int|null $key, int $page, int $perPage, array $countryIds = []): LengthAwarePaginator { $this->calls[] = ['ship', $key, $page, $perPage, $countryIds]; return $this->page(); }
            public function hostAgencies(string|int|null $key, int $page, int $perPage): LengthAwarePaginator { $this->calls[] = ['host', $key, $page, $perPage]; return $this->page(); }
            public function ownedAgencyIdsQuery(\App\Support\Scope\PortalScope $scope): \Illuminate\Database\Query\Builder|\Illuminate\Database\Eloquent\Builder { return \Illuminate\Support\Facades\DB::table('users')->select('id')->whereRaw('0 = 1'); }
            public function agencyCard(\App\Models\User $user): string { return ''; }
            public function installed(): bool { return true; }
            public function hostAgencyById(int $id): ?\Illuminate\Database\Eloquent\Model { return null; }
            public function agencyCardResource(\Illuminate\Database\Eloquent\Model $agency): \Illuminate\Http\Resources\Json\JsonResource { return new \Illuminate\Http\Resources\Json\JsonResource([]); }
            public function averageHostAgencyCoins(?\Closure $scope = null): ?float { return null; }
            public function pageInCountries(array $countryIds, int $perPage, string $pageName, bool $withOwner = false, bool $newestFirst = true): LengthAwarePaginator { return $this->page(); }
            public function isChargeAgent(\App\Models\User $user): bool { return false; }
            public function withoutChargeAgents(\Illuminate\Database\Eloquent\Builder $users): \Illuminate\Database\Eloquent\Builder { return $users; }
            public function nextLadderDiamonds(int $diamonds): ?int { return null; }
            public function managedAgencyIds(int $userId): array { return []; }
        };
    }

    public function test_one_owner_at_a_time_and_the_same_owner_again_replaces(): void
    {
        $first = $this->recording();
        AgencyDirectories::register('agencies', $first);
        AgencyDirectories::register('agencies', $second = $this->recording());
        $this->assertSame($second, AgencyDirectories::current());

        $this->expectException(\LogicException::class);
        AgencyDirectories::register('somebody-else', $this->recording());
    }

    public function test_the_search_repository_asks_the_directory_for_the_pickers_it_no_longer_queries(): void
    {
        AgencyDirectories::register('agencies', $dir = $this->recording());
        // the pickers left the base user hub (4853912b8a): the BD one is the bd add-on's, the agency ones the agencies feature's
        $repo = new class { public function __call($m, $a) { foreach ([\Modules\Bd\Services\BdUserSearch::class, \Modules\AgencyApp\Services\AgencyUserSearch::class] as $c) { if (method_exists($c, $m)) { return app($c)->$m(...$a); } } throw new \BadMethodCallException($m); } };

        $repo->user_bd2('k', 2, 10);
        $repo->searchInAgency('k', 1, 5);
        $repo->countryAgencies('k', 1, 5, [3, 4]);
        $repo->searchInHostAgency('k', 1, 5);

        $this->assertSame([['bds', 'k', 2, 10], ['ship', 'k', 1, 5, []], ['ship', 'k', 1, 5, [3, 4]], ['host', 'k', 1, 5]], $dir->calls);
    }

    public function test_the_base_files_name_no_agency_model_for_these_reads(): void
    {
        foreach ([
            'app/Domain/Repositories/UserSearchRepository.php' => '/\bAgency::|\bBd::|\bShippingAgency::|use App\\\\Models\\\\(Agency|Bd|ShippingAgency);/',
            'app/Admin/Controllers/UserController.php' => '/\bAgency::|use App\\\\Models\\\\Agency;/',
            'Modules/AgencyApp/Http/Controllers/Admin/Concerns/SharedUserListScreen.php' => '/\bAgency::|use App\\\\Models\\\\Agency;/',
            'app/Traits/AdminTraits/ManagesPortalUserForm.php' => '/\bAgency::|use App\\\\Models\\\\Agency;/',
        ] as $file => $pattern) {
            $this->assertDoesNotMatchRegularExpression($pattern, file_get_contents(base_path($file)), $file);
        }
    }

    public function test_the_free_users_screen_names_no_achievement_or_reels_or_moments_class(): void
    {
        $src = file_get_contents(base_path('Modules/AgencyApp/Http/Controllers/Admin/FreeUserController.php'));

        $this->assertDoesNotMatchRegularExpression('/UserAchievementService|Modules\\\\(Moment|Reals|Vip)\\\\/', $src);
        $this->assertStringNotContainsString('function realList', $src);
        $this->assertStringNotContainsString('function momentList', $src);
    }

    /**
     * Any well-formed key a feature registers (the registry stopped holding a list of the base view's tabs), one owner per key, and a loader
     * served only while its owner is on (f26cc657d0): the owner here is this feature, on whenever this test runs.
     */
    public function test_profile_tab_data_takes_a_well_formed_key_has_one_owner_and_serves_a_switched_on_owner(): void
    {
        ProfileTabData::flush();
        $this->assertFalse(ProfileTabData::has('user-agency'));
        $this->assertSame([], ProfileTabData::load('user-agency', new User(), request()));

        ProfileTabData::register('user-agency', 'agencies', fn () => ['rows' => 'P']);
        ProfileTabData::register('user-agency', 'agencies', fn () => ['rows' => 'Q']);
        $this->assertSame(['rows' => 'Q'], ProfileTabData::load('user-agency', new User(), request()));

        try {
            ProfileTabData::register('user-agency', 'other', fn () => []);
            $this->fail('a second owner took the user-agency data');
        } catch (\LogicException) {
            $this->addToAssertionCount(1);
        }
        ProfileTabData::flush();
        $this->expectException(\InvalidArgumentException::class);
        ProfileTabData::register('Not A Key!', 'agencies', fn () => []);
    }

    private function loginAdmin(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('The admin screens need the MySQL schema.');
        }
        Cache::flush();
        DB::table('admin_users')->where('id', 1)->delete();
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-u4-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA U4', 'type' => 'employee',
            'country_id' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insertOrIgnore(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(Admin::findOrFail($id), 'admin');
    }

    /** the base's own profile (112f3733b7) opens on its overview and offers its devices and bans tabs; every other tab is a feature's */
    public function test_the_admin_profile_has_no_packs_earnings_agency_charge_level_or_coins_tab_and_opens_on_the_overview(): void
    {
        $this->loginAdmin();
        ProfileTabData::flush();
        $user = User::factory()->create();

        $html = $this->get('/admin/users/' . $user->id)->assertOk()->getContent();

        foreach (['packs-tab', 'earnings-tab', 'user-agency-tab', 'charge-tab', 'level-tab', 'user-coins-tab', '?tab=packs', '?tab=earnings', '?tab=user-agency', '?tab=charge', '?tab=level', '?tab=user-coins'] as $gone) {
            $this->assertStringNotContainsString($gone, $html, $gone);
        }
        $this->assertStringContainsString('?tab=overview', $html);
        $this->assertStringContainsString('?tab=bans', $html, 'the bans tab is the base\'s own');
    }

    public function test_the_admin_profile_draws_no_tab_for_a_registration_of_profile_tab_data(): void
    {
        $this->loginAdmin();
        ProfileTabData::flush();
        ProfileTabData::register('packs', 'mall', fn () => []);
        ProfileTabData::register('user-agency', 'agencies', fn () => []);
        $user = User::factory()->create();

        $html = $this->get('/admin/users/' . $user->id)->assertOk()->getContent();

        // the data of these tabs feeds the region/country/bd portals' profiles; the admin's own profile draws a feature's tab through ProfileTabs only
        $this->assertStringNotContainsString('id="packs-tab"', $html);
        $this->assertStringNotContainsString('id="user-agency-tab"', $html);
        ProfileTabData::flush();
    }

    public function test_the_official_message_selector_is_known_only_when_the_feature_registered_it(): void
    {
        OfficialMessageAudiences::flush();
        $this->assertNull(OfficialMessageAudiences::selector('agency'));

        OfficialMessageAudiences::register('agency', 'agencies', fn () => [], \Modules\AgencyApp\Selectables\Agencies::class);
        OfficialMessageAudiences::register('bds', 'bd', fn () => []);
        $this->assertSame(\Modules\AgencyApp\Selectables\Agencies::class, OfficialMessageAudiences::selector('agency'));
        $this->assertNull(OfficialMessageAudiences::selector('bds'), 'no selector registered: the form draws no picker');
        $this->assertNull(OfficialMessageAudiences::selector('nonsense'));
    }

    public function test_the_official_messages_screen_names_no_agency_selectable(): void
    {
        $src = file_get_contents(base_path('Modules/CustomerService/Admin/Controllers/Portal/PortalOfficialMessagesController.php'));

        $this->assertDoesNotMatchRegularExpression('/App\\\\Selectables\\\\(Agencies|Bds|Families|ShippingAgencies)/', $src);
    }

    public function test_the_notification_screen_names_no_country_class_and_asks_the_portal_registry(): void
    {
        $src = file_get_contents(base_path('app/Admin/Controllers/Screens/NotificationScreenController.php'));

        $this->assertStringNotContainsString('Modules\\Country', $src);
        $this->assertStringNotContainsString('AdminNotification', $src);
        $this->assertStringContainsString('NotificationPortals::for', $src);
    }

    public function test_the_admin_portal_is_the_bases_own_and_another_portal_comes_from_its_feature(): void
    {
        NotificationPortals::flush();

        $this->assertInstanceOf(AdminNotificationPortal::class, NotificationPortals::for('admin'));
        $this->assertFalse(NotificationPortals::for('admin')->rowActions());
        $this->assertSame('as stored', NotificationPortals::for('admin')->messageText('as stored', ['x' => 1]));

        try {
            NotificationPortals::for('country');
            $this->fail('an unregistered portal answered');
        } catch (\LogicException) {
            $this->addToAssertionCount(1);
        }

        NotificationPortals::register('country', 'admin_positions', new \Modules\AdminPositions\Country\Admin\CountryNotificationPortal());
        $this->assertTrue(NotificationPortals::for('country')->rowActions());
        NotificationPortals::register('country', 'admin_positions', new \Modules\AdminPositions\Country\Admin\CountryNotificationPortal());

        $this->expectException(\LogicException::class);
        NotificationPortals::register('country', 'someone-else', new AdminNotificationPortal());
    }

    public function test_the_admin_key_is_not_for_a_feature_to_take(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        NotificationPortals::register('admin', 'x', new AdminNotificationPortal());
    }
}
