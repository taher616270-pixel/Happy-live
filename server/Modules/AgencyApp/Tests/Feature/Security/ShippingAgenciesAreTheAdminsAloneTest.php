<?php

namespace Modules\AgencyApp\Tests\Feature\Security;

use App\Models\Admin;
use Encore\Admin\Facades\Admin as AdminFacade;
use Encore\Admin\Layout\Content;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Modules\AgencyApp\Http\Controllers\Admin\Screens\Portal\CountryPortalAppearChargerAgencyController;
use Modules\AgencyApp\Http\Controllers\Admin\Screens\Portal\RegionPortalAppearChargerAgencyController;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Hesham's regions spec (1112, section 2), owner 2026-11-05: a charge agency is the platform admin's alone. The country and the region
 * portals list it and open it; nothing of theirs creates, edits, freezes or marks one - not the route table, not the controller, whatever
 * permission the account holds (the button gone AND the path refusing).
 */
class ShippingAgenciesAreTheAdminsAloneTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private const EVERY_SLUG = ['browse-shipping-agency', 'show-shipping-agency', 'create-shipping-agency', 'edit-shipping-agency', 'switches-switch-shipping-agency'];

    private int $country;

    protected function setUp(): void
    {
        parent::setUp();
        $this->country = (int) DB::table('countries')->insertGetId(['name' => 'QA-SAA-' . uniqid(), 'e_name' => 'QA-SAA-EN-' . uniqid(), 'status' => '1', 'created_at' => now(), 'updated_at' => now()]);
    }

    /** RED on agencies 1.7.4: both portals registered create, store, edit and update of charge-agencies */
    public function test_the_portals_route_only_the_list_the_page_and_the_profile(): void
    {
        foreach (['country', 'region'] as $portal) {
            $verbs = [];
            foreach (Route::getRoutes()->getRoutes() as $route) {
                if (str_starts_with($route->uri(), "{$portal}/charge-agencies")) {
                    $verbs[$route->uri()] = array_values(array_diff($route->methods(), ['HEAD']));
                }
            }
            $this->assertSame(['GET'], $verbs["{$portal}/charge-agencies"] ?? null, "{$portal}: the list is read-only");
            $this->assertSame(['GET'], $verbs["{$portal}/charge-agencies/{charge_agency}"] ?? null, "{$portal}: the page is read-only");
            $this->assertArrayNotHasKey("{$portal}/charge-agencies/create", $verbs, "{$portal}: a create form");
            $this->assertArrayNotHasKey("{$portal}/charge-agencies/{charge_agency}/edit", $verbs, "{$portal}: an edit form");
        }
    }

    private function loginAs(string $type): void
    {
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-saa-' . $type . '-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA SAA ' . $type, 'type' => $type,
            'country_id' => $type === 'country' ? $this->country : 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        if ($type === 'region') {
            $region = DB::table('regions')->insertGetId(['name' => 'QA-SAA-R-' . uniqid(), 'manager_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('region_countries')->insert(['region_id' => $region, 'country_id' => $this->country, 'created_at' => now(), 'updated_at' => now()]);
        }
        $role = $this->adminRoleId('qa-saa-' . $type . '-' . uniqid(), ['name' => 'QA SAA ' . $type]);
        DB::table('admin_role_users')->insert(['role_id' => $role, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        foreach (self::EVERY_SLUG as $slug) {
            $pid = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?: DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'http_method' => '', 'http_path' => '', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->insert(['role_id' => $role, 'permission_id' => $pid, 'created_at' => now(), 'updated_at' => now()]);
        }
        Admin::flushAllCachedPermissions();
        \Illuminate\Support\Facades\Auth::shouldUse('admin');
        AdminFacade::guard()->login(Admin::findOrFail($id));
    }

    private function shippingAgency(): int
    {
        return (int) DB::table('agencies')->insertGetId([
            'name' => 'QA-SAA-SHIP-' . uniqid(), 'type' => 2, 'country_id' => $this->country, 'coins' => 0, 'is_frozen' => 0, 'status' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function refused(callable $call, string $what): void
    {
        try {
            $call();
            $this->fail("{$what} was not refused");
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode(), $what);
        }
    }

    /** RED on agencies 1.7.4: a country manager holding every permission created, edited and froze a charge agency */
    public function test_the_controller_refuses_every_write_of_both_portals_with_every_permission(): void
    {
        foreach (['country' => CountryPortalAppearChargerAgencyController::class, 'region' => RegionPortalAppearChargerAgencyController::class] as $portal => $class) {
            $this->loginAs($portal);
            $id = $this->shippingAgency();
            $before = DB::table('agencies')->where('id', $id)->first(['name', 'is_frozen', 'status']);
            $count = DB::table('agencies')->count();

            app()->instance('request', \Illuminate\Http\Request::create("/{$portal}/charge-agencies", 'POST', ['name' => 'QA-SAA-NEW', 'app_owner_id' => '1']));
            $this->refused(fn () => app($class)->store(), "{$portal} store");
            $this->refused(fn () => app($class)->create(app(Content::class)), "{$portal} create");
            $this->refused(fn () => app($class)->edit($id, app(Content::class)), "{$portal} edit");
            app()->instance('request', \Illuminate\Http\Request::create("/{$portal}/charge-agencies/{$id}", 'PUT', ['is_frozen' => '1', '_edit_inline' => 'true']));
            $this->refused(fn () => app($class)->update($id), "{$portal} inline freeze");
            app()->instance('request', \Illuminate\Http\Request::create("/{$portal}/charge-agencies/{$id}", 'PUT', ['name' => 'QA-SAA-RENAMED']));
            $this->refused(fn () => app($class)->update($id), "{$portal} update");

            $this->assertSame($count, DB::table('agencies')->count(), "{$portal}: a row was created");
            $this->assertEquals($before, DB::table('agencies')->where('id', $id)->first(['name', 'is_frozen', 'status']), "{$portal}: the row changed");
        }
    }

    /** RED on agencies 1.7.4: the country's default position held create-shipping-agency and edit-shipping-agency */
    public function test_the_country_position_gets_no_charge_agency_write_by_default(): void
    {
        $manifest = json_decode((string) file_get_contents(base_path('Modules/AgencyApp/feature.json')), true);
        $positions = [];
        $walk = function ($node) use (&$walk, &$positions): void {
            if (is_array($node)) {
                if (in_array($node['key'] ?? null, ['create-shipping-agency', 'edit-shipping-agency'], true)) {
                    $positions[$node['key']] = $node['default_positions'] ?? [];
                }
                array_map($walk, $node);
            }
        };
        $walk($manifest);

        $this->assertCount(2, $positions);
        foreach ($positions as $slug => $list) {
            $this->assertNotContains('country', $list, "{$slug} is a default of the country position");
            $this->assertNotContains('region', $list, "{$slug} is a default of the region position");
        }
    }
}
