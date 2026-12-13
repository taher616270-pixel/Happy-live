<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use App\Models\Admin;
use Illuminate\Support\Facades\DB;

/**
 * #344: a region manager only writes its own accounts, so the region agency and charge-agency screens are view-only: every
 * write verb (store, update, the inline switches) answers 403 and destroy / batch destroy has no route (405) and changes nothing. The Country
 * twins stay writable. And, since the hidden `admin_id` field was removed from the region forms (nothing reads
 * agencies.admin_id), a posted admin_id has no path to the row even if a write were ever opened.
 */
class RegionAgenciesAreViewOnlyTest extends RegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // the agency feature switch ('web-agency-feature' on these routes) is ON, so what refuses a write is the
        // controller's read-only rule and not a closed feature
        \Illuminate\Support\Facades\Cache::put('host_agency', 1);
    }

    private function country(): int
    {
        return (int) DB::table('countries')->insertGetId(['name' => 'RV-' . uniqid(), 'e_name' => 'rv' . uniqid(), 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function agency(int $countryId, int $type): int
    {
        return (int) DB::table('agencies')->insertGetId([
            'name' => 'RV-AG-' . uniqid(), 'type' => $type, 'country_id' => $countryId, 'is_frozen' => 0, 'coins' => 0, 'status' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function loginAsRegion(int $countryId, array $slugs): Admin
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'rv-region-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'RV', 'type' => 'region', 'country_id' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $regionId = DB::table('regions')->insertGetId(['name' => 'RV-R-' . uniqid(), 'manager_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('region_countries')->insert(['region_id' => $regionId, 'country_id' => $countryId, 'created_at' => now(), 'updated_at' => now()]);

        $roleId = $this->adminRoleId('rv-region-' . uniqid(), ['name' => 'RV region']);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($slugs as $slug) {
            $pid = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?: DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'http_method' => '', 'http_path' => '', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $pid, 'created_at' => now(), 'updated_at' => now()]);
        }
        Admin::flushAllCachedPermissions();

        $admin = Admin::findOrFail($adminId);
        $this->actingAs($admin, 'admin');

        return $admin;
    }

    /**
     * The status a write answers: the agencies screen refuses in the controller (403); the charge agencies screen has no write route on a
     * portal at all since the admin alone writes one (owner 2026-11-05, Hesham's regions spec 1112 section 2), so the router answers 405
     * (the controller's own 403 is ShippingAgenciesAreTheAdminsAloneTest).
     *
     * @return array<string, array{0: string, 1: int, 2: string[], 3: int}>
     */
    public static function screens(): array
    {
        return [
            'agencies' => ['/region/agencies', 1, ['browse-agency', 'create-agency', 'edit-agency', 'delete-agency'], 403],
            'charge agencies' => ['/region/charge-agencies', 2, ['browse-shipping-agency', 'create-shipping-agency', 'edit-shipping-agency', 'delete-shipping-agency'], 405],
        ];
    }

    /** @dataProvider screens */
    public function test_every_write_verb_is_refused_and_changes_nothing(string $base, int $type, array $slugs, int $refused): void
    {
        $country = $this->country();
        $one = $this->agency($country, $type);
        $two = $this->agency($country, $type);
        $before = DB::table('agencies')->whereIn('id', [$one, $two])->get(['id', 'name', 'is_frozen', 'status', 'country_id'])->all();
        $count = DB::table('agencies')->count();
        $this->loginAsRegion($country, $slugs);
        $xhr = ['X-Requested-With' => 'XMLHttpRequest'];

        $this->withHeaders($xhr)->post($base, ['name' => 'RV-NEW', 'status' => 1, 'type' => $type, 'admin_id' => 1, 'country_id' => $country])->assertStatus($refused);
        $this->withHeaders($xhr)->put("{$base}/{$one}", ['name' => 'RV-HACK', 'admin_id' => 1])->assertStatus($refused);
        $this->withHeaders($xhr)->put("{$base}/{$one}", ['_edit_inline' => 'true', 'is_frozen' => 1])->assertStatus($refused);
        $this->withHeaders($xhr)->put("{$base}/{$one}", ['_edit_inline' => 'true', 'status' => 0])->assertStatus($refused);
        // the region portal registers no DELETE route for these screens at all (405); a 403 would be just as closed
        foreach (["{$base}/{$one}", "{$base}/{$one},{$two}"] as $url) {
            $this->assertContains($this->withHeaders($xhr)->delete($url)->getStatusCode(), [403, 405], "DELETE {$url} was not refused");
        }

        $this->assertSame($count, DB::table('agencies')->count(), 'a row was created or deleted');
        $this->assertEquals($before, DB::table('agencies')->whereIn('id', [$one, $two])->get(['id', 'name', 'is_frozen', 'status', 'country_id'])->all(), 'a row was changed');
        $this->assertSame(0, DB::table('agencies')->whereIn('id', [$one, $two])->whereNotNull('deleted_at')->count());
    }

    public function test_the_region_forms_carry_no_admin_id_field(): void
    {
        $country = $this->country();
        $this->loginAsRegion($country, []);

        foreach ([
            \Modules\AgencyApp\Http\Controllers\Admin\Screens\Portal\RegionPortalAgencyController::class,
            \Modules\AgencyApp\Http\Controllers\Admin\Screens\Portal\RegionPortalAppearChargerAgencyController::class,
        ] as $class) {
            $controller = app($class);
            $hook = new \ReflectionMethod($controller, 'additionalCreateHiddenField');
            $hook->setAccessible(true);

            $form = new \Encore\Admin\Form(new \Modules\AgencyApp\Entities\Agency());
            $before = count($form->builder()->fields());
            $argument = str_contains($class, 'AppearCharger') ? $form : new class {
                public array $calls = [];

                public function __call($name, $args)
                {
                    $this->calls[] = $name;

                    return $this;
                }
            };
            $hook->invoke($controller, $argument);

            $this->assertSame($before, count($form->builder()->fields()), "{$class} still adds a field");
            if (! $argument instanceof \Encore\Admin\Form) {
                $this->assertSame([], $argument->calls, "{$class} still builds a hidden row field");
            }
        }
    }
}
