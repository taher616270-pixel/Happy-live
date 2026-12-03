<?php

namespace Modules\PaymentGateways\Tests\Feature\Rbac;

use App\Models\Admin;
use Illuminate\Support\Facades\DB;
use Modules\PaymentGateways\Entities\ShippingAgency;
use Modules\PaymentGateways\Selectables\ShippingAgencies;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * The charge agency picker of a country account, and of an assistant of one, is cut by the territory the ACCOUNT SCOPE gives (the parent's country for
 * an assistant), never by the country the assistant's own row still says. An assistant whose manager was deleted has no territory (zero rows); one whose
 * manager was moved to another country sees that country's agencies; a live assistant sees his manager's country. The platform's own accounts are not cut.
 */
class ShippingAgenciesSelectableScopeTest extends RegressionTestCase
{
    /** @var list<int> */
    private array $countries = [];

    /** @var array<int,int> country id => the agency made in it */
    private array $agencies = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (! \App\Support\FeatureSwitch::isOn('admin_positions')) {
            $this->markTestSkipped('the regions feature (admin_positions) is not installed on this server: there is no country or region territory to cut by.');
        }

        // the three countries are made here when the database holds fewer: a skip is only for a feature that is not installed
        $have = DB::table('countries')->orderBy('id')->limit(3)->pluck('id')->map(fn ($id) => (int) $id)->all();
        while (count($have) < 3) {
            $row = ['name' => 'QA-SS-' . uniqid(), 'e_name' => 'QA-SS', 'coins' => 0, 'status' => 1];
            foreach (['phone_code' => '000', 'language' => 'en', 'iso' => 'S-' . uniqid(), 'iso3' => 'S3-' . uniqid(), 'flag' => '', 'continent_name' => 'QA', 'e_continent_name' => 'QA'] as $col => $val) {
                if (\Illuminate\Support\Facades\Schema::hasColumn('countries', $col)) {
                    $row[$col] = $val;
                }
            }
            $have[] = (int) DB::table('countries')->insertGetId($row);
        }
        $this->countries = $have;
        foreach ($this->countries as $country) {
            $this->agencies[$country] = (int) DB::table('agencies')->insertGetId([
                'type' => 2, 'Shipping_agency' => 1, 'owner_id' => 0, 'name' => 'SS-' . $country . '-' . uniqid(), 'coins' => 0,
                'country_id' => $country, 'is_frozen' => 0, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    private function account(string $type, ?int $countryId, ?int $parentId = null): int
    {
        return (int) DB::table('admin_users')->insertGetId([
            'email' => 'ss_' . uniqid(), 'password' => bcrypt('x'), 'name' => 'ss', 'type' => $type, 'country_id' => $countryId, 'parent_id' => $parentId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function actAs(int $id): void
    {
        $this->app['auth']->forgetGuards();
        $actor = Admin::findOrFail($id);
        $this->actingAs($actor, 'admin');
        $this->app['auth']->shouldUse('admin');
        \Encore\Admin\Facades\Admin::guard()->setUser($actor);
    }

    /** the ids of OUR three agencies the picker offers */
    private function offered(): array
    {
        $query = ShippingAgency::query()->whereIn('id', array_values($this->agencies));
        ShippingAgencies::constrain($query);

        return $query->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all();
    }

    public function test_an_assistant_sees_the_country_of_his_manager_not_the_one_his_own_row_says(): void
    {
        [$c1, $c2] = $this->countries;
        $manager = $this->account('country', $c1);
        $assistant = $this->account('sub_country', $c2, $manager);   // his own row says country 2
        $this->actAs($assistant);

        $this->assertSame([$this->agencies[$c1]], $this->offered(), 'control: a live assistant sees his manager\'s country only');
    }

    public function test_an_assistant_whose_manager_was_deleted_sees_no_agency(): void
    {
        [$c1, $c2] = $this->countries;
        $manager = $this->account('country', $c1);
        $assistant = $this->account('sub_country', $c2, $manager);
        DB::table('admin_users')->where('id', $manager)->update(['deleted_at' => now()]);
        $this->actAs($assistant);

        $this->assertSame([], $this->offered(), 'no territory: not the country his own row still says');
    }

    public function test_an_assistant_whose_manager_moved_to_another_country_sees_the_new_one(): void
    {
        [$c1, $c2, $c3] = $this->countries;
        $manager = $this->account('country', $c1);
        $assistant = $this->account('sub_country', $c2, $manager);
        DB::table('admin_users')->where('id', $manager)->update(['country_id' => $c3]);
        $this->actAs($assistant);

        $this->assertSame([$this->agencies[$c3]], $this->offered());
    }

    public function test_a_country_manager_sees_his_own_country_and_a_platform_account_is_not_cut(): void
    {
        [$c1] = $this->countries;
        $this->actAs($this->account('country', $c1));
        $this->assertSame([$this->agencies[$c1]], $this->offered());

        $this->actAs($this->account('employee', null));
        $this->assertSame(array_values(collect($this->agencies)->sort()->all()), $this->offered(), 'control: a platform account sees all three');
    }

    private function region(int $managerId, int ...$countryIds): int
    {
        $id = (int) DB::table('regions')->insertGetId(['name' => 'QA-R-' . uniqid(), 'manager_id' => $managerId, 'coins' => 0, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($countryIds as $country) {
            DB::table('region_countries')->insert(['region_id' => $id, 'country_id' => $country, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $id;
    }

    public function test_a_region_account_sees_only_the_agencies_of_the_countries_of_its_region(): void
    {
        [$c1, $c2, $c3] = $this->countries;
        $regionA = $this->account('region', null);
        $regionB = $this->account('region', null);
        $this->region($regionA, $c1);
        $this->region($regionB, $c2, $c3);

        $this->actAs($regionA);
        $this->assertSame([$this->agencies[$c1]], $this->offered(), 'region A: its country only, not the countries of region B');

        $this->actAs($regionB);
        $this->assertSame(collect([$this->agencies[$c2], $this->agencies[$c3]])->sort()->values()->all(), $this->offered(), 'region B: its two countries');
    }

    public function test_an_assistant_of_a_region_sees_the_countries_of_the_region_of_his_manager(): void
    {
        [$c1, $c2] = $this->countries;
        $manager = $this->account('region', null);
        $this->region($manager, $c1);
        $assistant = $this->account('sub_region', $c2, $manager);
        $this->actAs($assistant);

        $this->assertSame([$this->agencies[$c1]], $this->offered());
    }

    public function test_a_region_with_no_country_sees_no_agency(): void
    {
        $this->actAs($this->account('region', null));

        $this->assertSame([], $this->offered(), 'closed scope: no territory, no agency');
    }
}
