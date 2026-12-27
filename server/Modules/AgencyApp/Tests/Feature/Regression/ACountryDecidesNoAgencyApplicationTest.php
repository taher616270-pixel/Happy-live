<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use App\Admin\Support\PortalHandleActions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\LeavesTheDatabaseAsItFoundIt;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Owner 11-12: an agency application is approved or refused by the platform admin from the panel - never by a country account (nor by a
 * BD). The country portal's request screen and its two decisions are gone, and the three slugs of it are no country position's: their
 * country permission_types rows and their grants to the country roles are taken by a migration, kept, and given back by down().
 * (Who presses the decisions, on which panel: AgencyDecisionActionsStayInTheDecidersScopeTest.)
 *
 * The migration's DDL commits: the class remembers the database and puts every table back when it ends.
 */
class ACountryDecidesNoAgencyApplicationTest extends TestCase
{
    use LeavesTheDatabaseAsItFoundIt;
    use ProvisionsAdminRbac;

    private const SLUGS = ['browse-request-agencies', 'accept-agency-request-agencies', 'refuse-agency-request-agencies'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->rememberTheDatabase();
    }

    private function migration(): object
    {
        return require base_path('Modules/AgencyApp/Database/Migrations/2026_11_12_230000_a_country_decides_no_agency_application.php');
    }

    /** RED on the parent: country/request-agencies was a screen of the country portal, and its decisions ran there */
    public function test_the_country_portal_has_no_request_screen_and_runs_no_decision(): void
    {
        $left = [];
        foreach (Route::getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'country/request-agencies') || str_starts_with($route->uri(), 'region/request-agencies')) {
                $left[] = $route->uri();
            }
        }
        $this->assertSame([], $left, 'a request screen of a portal is still there');
        $this->assertTrue(Route::has('admin.request-agencies.index'), 'the control: the platform admin\'s request screen is there');

        $actions = array_keys(PortalHandleActions::for('country'));
        $this->assertNotContains(\Modules\AgencyApp\Actions\AcceptAgencyAction::class, $actions);
        $this->assertNotContains(\Modules\AgencyApp\Actions\RefuseAgencyAction::class, $actions);
        $this->assertContains(\Modules\AgencyApp\Actions\ChangeUsersAgencyAction::class, $actions, 'the control: the country portal still runs its agencies\' row action');
    }

    /**
     * The rule itself, under the door: the decisions are not on the country portal's _handle_action_ (above), and even reached another way
     * the scope answers no - a country account decides no application, its own country's included; and an agency of another country is
     * not its tenancy because its bd_id is the account (the row action the country portal keeps, ChangeUsersAgencyAction, asks the same).
     */
    public function test_the_scope_gives_a_country_account_no_application_and_no_agency_through_its_bd_id(): void
    {
        $country = (int) DB::table('countries')->insertGetId(['name' => 'QA-CDNA-' . uniqid(), 'e_name' => 'QA-CDNA-' . uniqid(), 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $other = (int) DB::table('countries')->insertGetId(['name' => 'QA-CDNA-' . uniqid(), 'e_name' => 'QA-CDNA-' . uniqid(), 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $account = (int) DB::table('admin_users')->insertGetId(['email' => 'qa-cdna-s-' . uniqid() . '@x.test', 'password' => bcrypt('x'), 'name' => 'QA CDNA S', 'type' => 'country', 'country_id' => $country, 'created_at' => now(), 'updated_at' => now()]);
        $agency = fn (int $in, ?int $bd, int $status) => \Modules\AgencyApp\Entities\Agency::findOrFail((int) DB::table('agencies')->insertGetId(['name' => 'QA-CDNA-A-' . uniqid(), 'type' => 1, 'country_id' => $in, 'bd_id' => $bd, 'status' => $status, 'created_at' => now(), 'updated_at' => now()]));
        $actor = \App\Models\Admin::findOrFail($account);
        $this->actingAs($actor, 'admin');
        $ask = function (object $action, string $method, $agency) use ($actor): bool {
            $m = new \ReflectionMethod($action, $method);
            $m->setAccessible(true);

            return (bool) $m->invoke($action, $actor, $agency);
        };

        $accept = new \Modules\AgencyApp\Actions\AcceptAgencyAction();
        $this->assertFalse($ask($accept, 'agencyRequestInScope', $agency($country, null, 0)), 'a country account decides an application of its own country');
        $this->assertFalse($ask($accept, 'agencyRequestInScope', $agency($other, $account, 0)), 'a country account decides an application it is named the BD of');

        $move = new \Modules\AgencyApp\Actions\ChangeUsersAgencyAction();
        $this->assertFalse($ask($move, 'agencyInScope', $agency($other, $account, 1)), 'an agency of another country is the account\'s through its bd_id');
        $this->assertTrue($ask($move, 'agencyInScope', $agency($country, null, 1)), 'the control: an agency of the account\'s own country is its');
    }

    public function test_the_migration_takes_the_country_side_of_the_three_slugs_keeps_it_and_down_gives_it_back(): void
    {
        foreach (['permission_types_country_requests_backup_20261112', 'admin_role_permissions_country_requests_backup_20261112'] as $backup) {
            if (\Illuminate\Support\Facades\Schema::hasTable($backup)) {
                DB::table($backup)->delete();
            }
        }
        $permissions = [];
        foreach (self::SLUGS as $slug) {
            $permissions[$slug] = (int) (DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?: DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'http_method' => '', 'http_path' => '', 'created_at' => now(), 'updated_at' => now()]));
            foreach (['admin', 'country'] as $type) {
                DB::table('permission_types')->where('permission_id', $permissions[$slug])->where('type', $type)->exists()
                    || DB::table('permission_types')->insert(['permission_id' => $permissions[$slug], 'type' => $type, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
        $countryRole = $this->adminRoleId('country');
        $account = (int) DB::table('admin_users')->insertGetId(['email' => 'qa-cdna-' . uniqid() . '@x.test', 'password' => bcrypt('x'), 'name' => 'QA CDNA', 'type' => 'country', 'created_at' => now(), 'updated_at' => now()]);
        $assistantRole = $this->adminRoleId('qa-cdna-assistants-' . uniqid(), ['admin_id' => $account]);
        $staffRole = $this->adminRoleId('qa-cdna-staff-' . uniqid());
        foreach ([$countryRole, $assistantRole, $staffRole] as $role) {
            foreach ($permissions as $id) {
                DB::table('admin_role_permissions')->where('role_id', $role)->where('permission_id', $id)->exists()
                    || DB::table('admin_role_permissions')->insert(['role_id' => $role, 'permission_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
        $grants = fn (int $role) => DB::table('admin_role_permissions')->where('role_id', $role)->whereIn('permission_id', $permissions)->count();
        $types = fn (string $type) => DB::table('permission_types')->whereIn('permission_id', $permissions)->where('type', $type)->count();
        // the country account holds the country role: its cached set is the one the taken grants leave stale
        DB::table('admin_role_users')->insert(['role_id' => $countryRole, 'user_id' => $account, 'created_at' => now(), 'updated_at' => now()]);
        // the account's cached permission sets, under the four keys the panel reads: up() must forget each (the migration writes the forget out)
        $cacheKeys = fn (int $id): array => ["admin_user_permissions_{$id}_v" . \Illuminate\Support\Facades\Cache::get('admin_perm_cache_version', 1), "user_permissions_{$id}_v" . \Illuminate\Support\Facades\Cache::get('admin_perm_cache_version', 1), "admin_user_permissions_{$id}", "user_permissions_{$id}"];
        foreach ($cacheKeys($account) as $key) {
            \Illuminate\Support\Facades\Cache::put($key, 'stale', 600);
        }

        $this->migration()->up();
        $this->assertSame(0, $grants($countryRole), 'the country role kept a slug of the request screen');
        foreach ($cacheKeys($account) as $key) {
            $this->assertFalse(\Illuminate\Support\Facades\Cache::has($key), "up() left the cached set {$key}");
        }
        $this->assertSame(0, $grants($assistantRole), 'a role a country account made kept a slug of the request screen');
        $this->assertSame(3, $grants($staffRole), 'a role of the platform panel lost a slug');
        $this->assertSame(0, $types('country'), 'a slug is still grantable to a country role');
        $this->assertSame(3, $types('admin'), 'a slug is no longer the admin\'s');
        $this->assertSame(3, DB::table('admin_permissions')->whereIn('id', $permissions)->count(), 'a permission was deleted');

        // granted again between two runs (an old seeder): taken again, kept once
        DB::table('admin_role_permissions')->insert(['role_id' => $countryRole, 'permission_id' => $permissions['browse-request-agencies'], 'created_at' => now(), 'updated_at' => now()]);
        $this->migration()->up();
        $this->assertSame(0, $grants($countryRole));
        $this->assertSame(1, DB::table('admin_role_permissions_country_requests_backup_20261112')->where('role_id', $countryRole)->where('permission_id', $permissions['browse-request-agencies'])->count(), 'the second run kept a second copy');

        $this->migration()->down();
        $this->migration()->down();
        $this->assertSame(3, $grants($countryRole), 'down() did not give the country role its grants back once');
        $this->assertSame(3, $grants($assistantRole), 'down() did not give the assistants\' role its grants back once');
        $this->assertSame(3, $types('country'), 'down() did not give the country rows back once');
    }
}
