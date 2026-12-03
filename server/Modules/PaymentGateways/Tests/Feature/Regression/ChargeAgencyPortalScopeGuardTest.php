<?php

namespace Modules\PaymentGateways\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use App\Models\Admin;
use Illuminate\Support\Facades\DB;
use Modules\PaymentGateways\Http\Controllers\Panel\ChargeAgencyController;

/**
 * Stage 10 cross-portal unification (meow-live-backend#233), §10.
 *
 * `ChargeAgencyController` (the "agency-country" / شاشة وكالة الشحن screen) is
 * already the target shape every other duplicated screen in §10 is meant to
 * reach: ONE controller, registered ONCE under the admin route prefix, with
 * the portal scope resolved through the shared, fail-closed
 * `AdminRegionScopeService` (via `Common::filteredAreaIds()`) rather than a
 * copy per portal. Confirmed: no second `ChargeAgencyController` exists
 * anywhere in app/ or Modules/ (grep, 2026-09-29).
 *
 * This is the standing guard that was missing for that already-correct
 * design (locking in what §0 of docs/PORTAL-UNIFICATION.md calls "0
 * unreviewed pairs" — this one was never reviewed by a test at all). It
 * drives the REAL controller's grid() query end-to-end, not a
 * reimplementation of the scope predicate, so a future edit to grid() or to
 * AdminRegionScopeService that reintroduces a leak fails this test.
 */
class ChargeAgencyPortalScopeGuardTest extends RegressionTestCase
{
    private function makeCountry(string $tag): int
    {
        return DB::table('countries')->insertGetId([
            'name' => "QA-CA-{$tag}-" . uniqid(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function makeCountryManager(int $countryId): int
    {
        return DB::table('admin_users')->insertGetId([
            'email' => 'qa-ca-cm-' . uniqid(), 'password' => bcrypt('x'),
            'name' => 'QA-CA-CM', 'type' => 'country', 'country_id' => $countryId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** Region manager owning a region that contains exactly $countryIds. */
    private function makeRegionManager(array $countryIds): int
    {
        $amId = DB::table('admin_users')->insertGetId([
            'email' => 'qa-ca-am-' . uniqid(), 'password' => bcrypt('x'),
            'name' => 'QA-CA-AM', 'type' => 'region',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $regionId = DB::table('regions')->insertGetId([
            'name' => 'QA-CA-R-' . uniqid(), 'manager_id' => $amId, 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ($countryIds as $cid) {
            DB::table('region_countries')->insert([
                'region_id' => $regionId, 'country_id' => $cid, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        return $amId;
    }

    private function makeUnrestrictedAdmin(): int
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'qa-ca-adm-' . uniqid(), 'password' => bcrypt('x'),
            'name' => 'QA-CA-ADM', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('administrator');
        DB::table('admin_role_users')->insert([
            'role_id' => $roleId, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        return $id;
    }

    private function login(int $adminId): void
    {
        \Encore\Admin\Facades\Admin::guard()->login(Admin::find($adminId));
    }

    /** A shipping agency (agencies.type = 2, matched by ShippingAgencyScope) in $countryId, with its charge_agencies row. */
    private function makeChargedAgency(int $countryId): int
    {
        $agencyId = DB::table('agencies')->insertGetId([
            'name' => 'QA-CA-AG-' . uniqid(), 'app_owner_id' => null, 'type' => 2,
            'country_id' => $countryId, 'is_frozen' => 0, 'coins' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('charge_agencies')->insert([
            'agency_id' => $agencyId, 'created_at' => now(), 'updated_at' => now(),
        ]);
        return $agencyId;
    }

    /** Runs the controller's real grid() and returns the visible agency_id values. */
    private function visibleAgencyIds(): array
    {
        $ctrl = new ChargeAgencyController();
        $grid = new \ReflectionMethod($ctrl, 'grid');
        $grid->setAccessible(true);

        $builtGrid = $grid->invoke($ctrl);

        return $builtGrid->model()->getQueryBuilder()->get()->pluck('agency_id')->all();
    }

    public function test_country_manager_sees_only_his_own_country_charge_agency(): void
    {
        $countryA = $this->makeCountry('A');
        $countryB = $this->makeCountry('B');
        $agencyA = $this->makeChargedAgency($countryA);
        $agencyB = $this->makeChargedAgency($countryB);

        $this->login($this->makeCountryManager($countryA));

        $ids = $this->visibleAgencyIds();

        $this->assertContains($agencyA, $ids, "Country A manager must see A's own charge-agency row.");
        $this->assertNotContains($agencyB, $ids, "Country B's charge-agency row must NOT leak to country A's manager.");
    }

    public function test_region_manager_sees_only_the_countries_in_his_region(): void
    {
        $countryA = $this->makeCountry('A2');
        $countryB = $this->makeCountry('B2');
        $agencyA = $this->makeChargedAgency($countryA);
        $agencyB = $this->makeChargedAgency($countryB);

        $this->login($this->makeRegionManager([$countryB]));

        $ids = $this->visibleAgencyIds();

        $this->assertContains($agencyB, $ids, "Region manager must see his in-scope country B's charge-agency row.");
        $this->assertNotContains($agencyA, $ids, "Country A's charge-agency row must NOT leak to a region manager scoped to B only.");
    }

    public function test_unrestricted_admin_sees_every_country(): void
    {
        $countryA = $this->makeCountry('A3');
        $countryB = $this->makeCountry('B3');
        $agencyA = $this->makeChargedAgency($countryA);
        $agencyB = $this->makeChargedAgency($countryB);

        $this->login($this->makeUnrestrictedAdmin());

        $ids = $this->visibleAgencyIds();

        $this->assertContains($agencyA, $ids, 'An unrestricted admin must see country A.');
        $this->assertContains($agencyB, $ids, 'An unrestricted admin must see country B.');
    }

    /**
     * Regression lock: no second ChargeAgencyController may appear. If this
     * stage's per-portal duplication pattern (Country/Region/BD each getting
     * their own copy) is ever reintroduced for this screen, this fails instead
     * of the leak going unnoticed the way §1 documents happened for 17 other
     * screens.
     */
    public function test_no_second_charge_agency_controller_exists(): void
    {
        $matches = [];
        foreach (['app', 'Modules'] as $root) {
            $dir = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($root)));
            foreach ($dir as $file) {
                if ($file->isFile() && $file->getFilename() === 'ChargeAgencyController.php') {
                    $matches[] = $file->getPathname();
                }
            }
        }

        $this->assertCount(
            1,
            $matches,
            "Exactly one ChargeAgencyController.php must exist (found: " . implode(', ', $matches) . ")."
        );
    }
}
