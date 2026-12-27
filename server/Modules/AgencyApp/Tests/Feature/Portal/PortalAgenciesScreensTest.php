<?php

namespace Modules\AgencyApp\Tests\Feature\Portal;

use Modules\AgencyApp\Http\Controllers\Api\UserPickersController as ApiUserController;
use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * #447 phase 2, step 3: the host-agencies and charger-agencies screens are ONE class each (PortalAgenciesController,
 * PortalShippingAgenciesController); the portals' shells carry a portal key. Pins what the characterization fixtures cannot name:
 * the data each portal gets, the owner pickers narrowed to the account's countries (decision: the country portal's picker listed every
 * user of the platform), an agency that is never deleted, and a country manager without a country refused first.
 */
class PortalAgenciesScreensTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private const AGENCIES = [
        'country' => \Modules\AgencyApp\Http\Controllers\Admin\Screens\Portal\CountryPortalAgencyController::class,
        'region' => \Modules\AgencyApp\Http\Controllers\Admin\Screens\Portal\RegionPortalAgencyController::class,
    ];

    private const SHIPPING = [
        'country' => \Modules\AgencyApp\Http\Controllers\Admin\Screens\Portal\CountryPortalAppearChargerAgencyController::class,
        'region' => \Modules\AgencyApp\Http\Controllers\Admin\Screens\Portal\RegionPortalAppearChargerAgencyController::class,
    ];

    /** @var array<string, int> */
    private array $c = [];

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL admin schema');
        }

        Cache::flush();
        Cache::put('host_agency', 1);
        config(['auth.defaults.guard' => 'admin']);
    }

    private function admin(array $attrs): Admin
    {
        return Admin::findOrFail(DB::table('admin_users')->insertGetId(array_merge([
            'email' => 'pa_' . uniqid(), 'password' => bcrypt('x'), 'name' => 'pa', 'created_at' => now(), 'updated_at' => now(),
        ], $attrs)));
    }

    private function country(string $l): int
    {
        return $this->c[$l] = (int) DB::table('countries')->insertGetId(['name' => "PA-{$l}-" . uniqid(), 'e_name' => "pa{$l}" . uniqid(), 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function user(string $name, ?int $country): int
    {
        return (int) DB::table('users')->insertGetId([
            'name' => $name, 'uid' => random_int(10000000, 99999999), 'country_id' => $country, 'agency_id' => 0, 'is_host' => 0,
            'is_bd' => 0, 'is_super_admin' => 0, 'is_sub_super_admin' => 0, 'is_area_manager' => 0, 'sub_area_manger' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function signIn(Admin $a): void
    {
        $this->app['auth']->forgetGuards();
        session()->flush();
        $this->actingAs($a, 'admin');
    }

    private function read(object|string $class, string $method, ...$args)
    {
        $object = is_object($class) ? $class : app($class);
        $m = new \ReflectionMethod($object, $method);
        $m->setAccessible(true);

        return $m->invoke($object, ...$args);
    }

    private function codeOf(callable $call): ?int
    {
        try {
            $call();

            return null;
        } catch (HttpException $e) {
            return $e->getStatusCode();
        }
    }

    // --- the data each portal gets ------------------------------------------------------------------------

    public function test_the_read_only_rule_and_the_links_are_the_portals_data(): void
    {
        $this->assertFalse($this->read(self::AGENCIES['country'], 'agencyPortalIsReadOnly'));
        $this->assertTrue($this->read(self::AGENCIES['region'], 'agencyPortalIsReadOnly'), '#344: region agencies are view-only');
        // a charge agency is the platform admin's alone (agencies 1.7.5, Hesham's regions spec 1112 section 2): the country lists and opens them
        $this->assertTrue($this->read(self::SHIPPING['country'], 'shippingAgencyPortalIsReadOnly'), '1.7.5: country charger agencies are view-only');
        $this->assertTrue($this->read(self::SHIPPING['region'], 'shippingAgencyPortalIsReadOnly'), '#344: region charger agencies are view-only');

        $this->assertStringContainsString('/country/agencies/profile/7', $this->read(self::AGENCIES['country'], 'portalAgencyProfileUrl', 7));
        $this->assertStringContainsString('region/profile-agency/7', $this->read(self::AGENCIES['region'], 'portalAgencyProfileUrl', 7));
        $this->assertStringContainsString('country/users/profile/7', $this->read(self::AGENCIES['country'], 'portalUserProfileUrl', 7));
        $this->assertStringContainsString('region/users/profile/7', $this->read(self::AGENCIES['region'], 'portalUserProfileUrl', 7));
        $this->assertStringContainsString('shipping-agencies/profile/7', $this->read(self::SHIPPING['country'], 'portalShippingAgencyProfileUrl', 7));
        $this->assertStringContainsString('region/profile-shipping-agency/7', $this->read(self::SHIPPING['region'], 'portalShippingAgencyProfileUrl', 7));
        $this->assertStringContainsString('country/users/7', $this->read(self::SHIPPING['country'], 'portalUserShowUrl', 7));
        $this->assertStringContainsString('region/users/7', $this->read(self::SHIPPING['region'], 'portalUserShowUrl', 7));

        // one picker per screen type for both portals: any BD (#338), owners narrowed by who is asking
        foreach (self::AGENCIES as $class) {
            $this->assertSame('/api/search/users-bd2', $this->read($class, 'bdSearchAjaxUrl'));
            $this->assertSame('/api/search/users3', $this->read($class, 'ownerSearchAjaxUrl'));
        }
        foreach (self::SHIPPING as $class) {
            $this->assertSame('/api/search/users5', $this->read($class, 'ownerSearchAjaxUrl'));
        }
    }

    /**
     * The agency profile of a country or region portal links into that portal: its Go Back is the portal's agencies list, the owner of a
     * charge agency is the portal's user profile. They named the BD panel's routes (route('bd.agencies.index'), bd_url('/charges'),
     * bd/users/profile/...) - which is gone (B4): no link of the page leaves the portal.
     */
    public function test_the_agency_profile_of_a_portal_links_into_that_portal_only(): void
    {
        $country = $this->country('LINKS');
        $owner = $this->user('PA-LINKS-OWNER', $country);
        $agency = (int) DB::table('agencies')->insertGetId(['name' => 'PA-LINKS-HOST', 'type' => 1, 'country_id' => $country, 'app_owner_id' => $owner, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $shipping = (int) DB::table('agencies')->insertGetId(['name' => 'PA-LINKS-SHIP', 'type' => 2, 'country_id' => $country, 'app_owner_id' => $owner, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('users')->where('id', $owner)->update(['agency_id' => $agency]);

        $countryManager = $this->admin(['type' => 'country', 'country_id' => $country]);
        $regionManager = $this->admin(['type' => 'region', 'country_id' => 0]);
        $region = (int) DB::table('regions')->insertGetId(['name' => 'PA-LINKS-R-' . uniqid(), 'manager_id' => $regionManager->id, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('region_countries')->insert(['region_id' => $region, 'country_id' => $country, 'created_at' => now(), 'updated_at' => now()]);
        // the role that holds '*' (a permission slug of another name is not '*': the profile's Permission::check answered "Permission denied"
        // and exit()ed the run); the portal scope still applies to the account
        foreach ([$countryManager, $regionManager] as $manager) {
            DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $manager->id, 'created_at' => now(), 'updated_at' => now()]);
        }
        Admin::flushAllCachedPermissions();

        $hrefs = function (Admin $as, string $uri): array {
            $this->signIn($as);
            $html = (string) $this->get($uri)->assertOk()->getContent();
            $this->assertStringNotContainsString('laravel-admin-exception-trace', $html, $uri . ' drew an exception');
            $dom = new \DOMDocument();
            @$dom->loadHTML('<?xml encoding="utf-8"?>' . $html);
            $out = [];
            foreach ((new \DOMXPath($dom))->query("//div[@id='pjax-container']//a[@href]") as $a) {
                $out[] = $a->getAttribute('href');
            }

            return $out;
        };

        foreach ([
            'country' => [$countryManager, "/country/agencies/profile/{$agency}", "/country/agencies/profile/{$shipping}", '/country/users/profile/' . $owner],
            'region' => [$regionManager, "/region/profile-agency/{$agency}", "/region/profile-agency/{$shipping}", '/region/users/profile/' . $owner],
        ] as $portal => [$as, $hostPage, $shippingPage, $ownerProfile]) {
            foreach ([$hostPage, $shippingPage] as $page) {
                $links = $hrefs($as, $page);
                $this->assertContains(url($portal . '/agencies'), $links, "{$portal} {$page}: Go Back is the portal's agencies list");
                $this->assertSame([], array_values(array_filter($links, fn (string $h) => str_contains($h, '/bd/') || str_ends_with($h, '/bd'))), "{$portal} {$page}: a link into the BD panel");
            }
            // by its path: the portal's URL helper and url() may differ in the scheme on a test request
            $paths = array_map(fn (string $h) => (string) parse_url($h, PHP_URL_PATH), $hrefs($as, $shippingPage));
            $this->assertContains($ownerProfile, $paths, "{$portal}: the charge agency's owner opens the portal's user profile");
        }
    }

    // --- the owner pickers ----------------------------------------------------------------------------------

    public function test_a_country_manager_and_a_region_pick_owners_from_their_own_countries_only(): void
    {
        $a = $this->country('A');
        $b = $this->country('B');
        $d = $this->country('D');
        $inA = $this->user('PA-OWNER-A', $a);
        $inB = $this->user('PA-OWNER-B', $b);
        $inD = $this->user('PA-OWNER-D', $d);
        $zero = $this->user('PA-OWNER-ZERO', 0);
        $none = $this->user('PA-OWNER-NULL', null);
        $names = [$inA => 'A', $inB => 'B', $inD => 'D', $zero => 'ZERO', $none => 'NULL'];

        $country = $this->admin(['type' => 'country', 'country_id' => $a]);
        $sub = $this->admin(['type' => 'sub_country', 'country_id' => $a, 'parent_id' => $country->id]);
        $countryless = $this->admin(['type' => 'country', 'country_id' => null]);
        $region = $this->admin(['type' => 'region', 'country_id' => 0]);
        $regionId = DB::table('regions')->insertGetId(['name' => 'PA-R-' . uniqid(), 'manager_id' => $region->id, 'created_at' => now(), 'updated_at' => now()]);
        foreach ([$a, $b] as $id) {
            DB::table('region_countries')->insert(['region_id' => $regionId, 'country_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        }
        $empty = $this->admin(['type' => 'region', 'country_id' => 0]);
        DB::table('regions')->insert(['name' => 'PA-R0-' . uniqid(), 'manager_id' => $empty->id, 'created_at' => now(), 'updated_at' => now()]);
        $platform = $this->admin(['type' => 'employee', 'country_id' => 0]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator', ['name' => 'Administrator']), 'user_id' => $platform->id, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();

        $listed = function (Admin $who, string $endpoint) use ($names) {
            $this->signIn($who);
            $request = Request::create('/api/search/' . $endpoint, 'GET', ['q' => 'PA-OWNER', 'page' => 1]);
            $this->app->instance('request', $request);
            $response = app(ApiUserController::class)->{$endpoint === 'users3' ? 'userAgency' : 'userAgencyShipping'}($request);
            $rows = $response->getData(true)['data'] ?? [];

            return collect(array_column($rows, 'id'))->map(fn ($i) => $names[(int) $i] ?? null)->filter()->sort()->values()->all();
        };

        foreach (['users3', 'users5'] as $endpoint) {
            $this->assertSame(['A'], $listed($country, $endpoint), "{$endpoint}: a country manager listed users of another country");
            $this->assertSame(['A'], $listed($sub, $endpoint), "{$endpoint}: a sub account");
            $this->assertSame([], $listed($countryless, $endpoint), "{$endpoint}: a country manager without a country listed users");
            $this->assertSame(['A', 'B'], $listed($region, $endpoint), "{$endpoint}: a region lists the users of its countries");
            $this->assertSame([], $listed($empty, $endpoint), "{$endpoint}: an empty region listed users (country 0 / none)");
            $this->assertSame(['A', 'B', 'D', 'NULL', 'ZERO'], $listed($platform, $endpoint), "{$endpoint}: the platform keeps its picker");
        }
    }

    // --- an agency is never deleted ------------------------------------------------------------------------

    public function test_destroy_is_refused_for_every_portal_and_still_judges_the_ids_first(): void
    {
        $a = $this->country('A');
        $b = $this->country('B');
        $country = $this->admin(['type' => 'country', 'country_id' => $a]);
        $region = $this->admin(['type' => 'region', 'country_id' => 0]);
        $regionId = DB::table('regions')->insertGetId(['name' => 'PA-R-' . uniqid(), 'manager_id' => $region->id, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('region_countries')->insert(['region_id' => $regionId, 'country_id' => $a, 'created_at' => now(), 'updated_at' => now()]);

        $agency = fn (int $type, int $country) => (int) DB::table('agencies')->insertGetId([
            'name' => 'PA-AG-' . uniqid(), 'type' => $type, 'country_id' => $country, 'is_frozen' => 0, 'coins' => 0, 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        foreach ([[1, self::AGENCIES], [2, self::SHIPPING]] as [$type, $classes]) {
            $own = $agency($type, $a);
            $foreign = $agency($type, $b);

            $this->signIn($country);
            $controller = app($classes['country']);
            // a charge agency is the platform admin's alone (agencies 1.7.5): the country's charge agency screen is read-only too, so its
            // write policy refuses (403) before the ids are judged; the country's host agencies still judge the ids, then refuse (405)
            [$refused, $notFound] = $type === 2 ? [403, 403] : [405, 404];
            $this->assertSame($refused, $this->codeOf(fn () => $controller->destroy((string) $own)), "type {$type}: an own agency was not refused");
            $this->assertSame($notFound, $this->codeOf(fn () => $controller->destroy((string) $foreign)), "type {$type}: a foreign agency");
            $this->assertSame($notFound, $this->codeOf(fn () => $controller->destroy("{$own},{$foreign}")), "type {$type}: a batch naming a foreign one");
            // a malformed batch is no id at all: refused (404) before any write policy, on both screens
            $this->assertSame(404, $this->codeOf(fn () => $controller->destroy("{$own},05")), "type {$type}: a malformed batch");
            $this->assertSame($refused, $this->codeOf(fn () => $controller->destroy("{$own},{$own}")), "type {$type}: a canonical batch of own agencies");

            $this->signIn($region);
            $this->assertSame(403, $this->codeOf(fn () => app($classes['region'])->destroy((string) $own)), "type {$type}: the region's write policy comes before the scope");

            $this->assertSame(0, DB::table('agencies')->whereIn('id', [$own, $foreign])->whereNotNull('deleted_at')->count(), "type {$type}: an agency was deleted");
            // and the rows are still there at all (a forceDelete leaves no deleted_at to find)
            $this->assertSame(2, DB::table('agencies')->whereIn('id', [$own, $foreign])->count(), "type {$type}: an agency row is gone");
        }
    }

    // --- a country manager without a country is refused first ----------------------------------------------

    public function test_a_country_manager_without_a_country_is_refused_before_the_form_is_judged(): void
    {
        $this->country('A');

        foreach ([null, 0] as $countryId) {
            $this->signIn($this->admin(['type' => 'country', 'country_id' => $countryId]));
            $this->app->instance('request', Request::create('/country/x', 'POST', ['name' => 'x', 'app_owner_id' => 1]));

            foreach ([self::AGENCIES['country'], self::SHIPPING['country']] as $class) {
                $this->assertSame(403, $this->codeOf(fn () => app($class)->store()), $class . ' answered a country manager without a country (' . var_export($countryId, true) . ')');
            }
        }
    }
}
