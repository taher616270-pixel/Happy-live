<?php

namespace Modules\AgencyApp\Tests\Feature\Portal;

use App\Helpers\Common;
use App\Models\Admin;
use Modules\AgencyApp\Entities\Agency;
use Modules\PaymentGateways\Entities\ShippingAgency;
use App\Models\User;
use Encore\Admin\Grid;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Http\Controllers\Admin\Screens\Portal\CountryPortalAgencyController as CountryAgency;
use Modules\AgencyApp\Http\Controllers\Admin\Screens\Portal\CountryPortalAgencyUserController as CountryAgencyUser;
use Modules\AgencyApp\Http\Controllers\Admin\Screens\Portal\CountryPortalAppearChargerAgencyController as CountryCharger;
use Modules\AgencyApp\Http\Controllers\Admin\Screens\Portal\RegionPortalAgencyController as RegionAgency;
use Modules\AgencyApp\Http\Controllers\Admin\Screens\Portal\RegionPortalAgencyUserController as RegionAgencyUser;
use Modules\AgencyApp\Http\Controllers\Admin\Screens\Portal\RegionPortalAppearChargerAgencyController as RegionCharger;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\Support\FillsRows;
use Tests\TestCase;

/**
 * Portal scope plan, step 3 (agencies, shipping agencies, agency users): the six `constrain*ToPortal` twins
 * now delegate to PortalScope::current()->constrain(). Each must select exactly the rows the old twin selected
 * - the old expression is written out here, frozen: region = whereIn(col, Common::areaIds()),
 * country = where(col, Auth::user()->country_id) - over rows of every country, of country 0 and of NO country.
 */
class ScopeStep3AgenciesParityTest extends TestCase
{
    use DatabaseTransactions, FillsRows, ProvisionsAdminRbac;

    private array $c = [];

    private array $accounts = [];

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        config(['auth.defaults.guard' => 'admin']);

        foreach (['A', 'B', 'C'] as $label) {
            $this->c[$label] = $this->fillRow('countries', ['name' => "S3-{$label}-" . uniqid(), 'e_name' => "s3{$label}" . uniqid(), 'status' => '1']);
        }

        $account = fn (string $type, $country, array $extra = []) => Admin::findOrFail($this->fillRow('admin_users', array_merge([
            'email' => 's3_' . uniqid(), 'password' => bcrypt('x'), 'name' => 's3', 'type' => $type, 'country_id' => $country, 
        ], $extra)));

        $this->accounts['region_AB'] = $account('region', 0);
        $this->region($this->accounts['region_AB']->id, [$this->c['A'], $this->c['B']]);
        $this->accounts['sub_region_AB'] = $account('sub_region', 0, ['parent_id' => $this->accounts['region_AB']->id]);
        $this->accounts['region_empty'] = $account('region', 0);
        $this->region($this->accounts['region_empty']->id, []);
        $this->accounts['country_A'] = $account('country', $this->c['A']);
        $this->accounts['sub_country_A'] = $account('sub_country', $this->c['A'], ['parent_id' => $this->accounts['country_A']->id]);
        $this->accounts['country_zero'] = $account('country', 0);
        $this->accounts['country_null'] = $account('country', null);
        Admin::flushAllCachedPermissions();

        // rows of every country and of NO country (NULL). agencies.country_id has a foreign key, so country 0 cannot
        // be an agency's; users.country_id has none and defaults to 0, so hosts also exist in country 0.
        foreach ([$this->c['A'], $this->c['B'], $this->c['C'], null] as $country) {
            $this->fillRow('agencies', ['name' => 'S3 agency', 'country_id' => $country, 'type' => 1]);
            $this->fillRow('agencies', ['name' => 'S3 shipping', 'country_id' => $country, 'type' => 2]);
            $this->fillRow('users', ['name' => 'S3 host', 'country_id' => $country, 'is_host' => 1]);
        }
        $this->fillRow('users', ['name' => 'S3 host', 'country_id' => 0, 'is_host' => 1]);
    }

    private function region(int $managerId, array $countries): void
    {
        $regionId = DB::table('regions')->insertGetId(['name' => 'S3 R' . uniqid(), 'manager_id' => $managerId, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($countries as $country) {
            DB::table('region_countries')->insert(['region_id' => $regionId, 'country_id' => $country, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    private function actAs(string $who): void
    {
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->accounts[$who], 'admin');
    }

    /** the controller's own (protected) hook, new behaviour */
    private function viaController(string $class, string $method, $query, array $args = [])
    {
        $controller = app()->make($class);
        $m = new \ReflectionMethod($controller, $method);
        $m->setAccessible(true);
        $out = $m->invoke($controller, $query, ...$args);

        return $out ?? $query;
    }

    private function ids($query): array
    {
        return $query->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /** @return array<string, array{0: string, 1: string, 2: string, 3: string}> */
    public static function twins(): array
    {
        $rows = [];
        foreach (['region_AB', 'sub_region_AB', 'region_empty'] as $who) {
            $rows["region agencies / {$who}"] = [$who, RegionAgency::class, 'constrainAgenciesToPortal', 'agencies'];
            $rows["region shipping / {$who}"] = [$who, RegionCharger::class, 'constrainShippingAgenciesToPortal', 'shipping'];
            $rows["region hosts / {$who}"] = [$who, RegionAgencyUser::class, 'constrainHostsToPortal', 'hosts'];
        }
        foreach (['country_A', 'sub_country_A', 'country_zero'] as $who) {
            $rows["country agencies / {$who}"] = [$who, CountryAgency::class, 'constrainAgenciesToPortal', 'agencies'];
            $rows["country shipping / {$who}"] = [$who, CountryCharger::class, 'constrainShippingAgenciesToPortal', 'shipping'];
            $rows["country hosts / {$who}"] = [$who, CountryAgencyUser::class, 'constrainHostsToPortal', 'hosts'];
        }

        return $rows;
    }

    private function fresh(string $kind)
    {
        return match ($kind) {
            'agencies' => Agency::query()->where('name', 'S3 agency'),
            'shipping' => ShippingAgency::query()->where('name', 'S3 shipping'),
            'hosts' => User::query()->where('name', 'S3 host')->where('is_host', 1),
        };
    }

    private function old(string $who, string $kind)
    {
        $query = $this->fresh($kind);

        return str_starts_with($who, 'region') || str_starts_with($who, 'sub_region')
            ? $query->whereIn('country_id', Common::areaIds())
            : $query->where('country_id', Auth::user()->country_id);
    }

    #[DataProvider('twins')]
    public function test_the_twin_selects_exactly_the_rows_it_selected_before(string $who, string $class, string $method, string $kind): void
    {
        $this->actAs($who);

        // an account that owns nothing (country 0, a region with no countries) reaches no row: the agreed fail-closed difference - the old twin matched country-0 rows
        $expected = in_array($who, ['country_zero', 'region_empty'], true) ? [] : $this->ids($this->old($who, $kind));
        $actual = $this->ids($this->viaController($class, $method, $this->fresh($kind)));

        $this->assertSame($expected, $actual, "{$who} / {$method}");
    }

    public function test_every_twin_answers_for_a_non_default_country_column(): void
    {
        $this->actAs('region_AB');
        $q = $this->viaController(RegionAgency::class, 'constrainAgenciesToPortal', Agency::query()->where('name', 'S3 agency'), ['agencies.country_id']);
        $this->assertSame(
            $this->ids(Agency::query()->where('name', 'S3 agency')->whereIn('agencies.country_id', Common::areaIds())),
            $this->ids($q)
        );
    }

    public function test_the_scope_is_what_it_should_be_for_the_main_cases(): void
    {
        $this->actAs('region_AB');
        $this->assertCount(2, $this->ids($this->viaController(RegionAgency::class, 'constrainAgenciesToPortal', $this->fresh('agencies'))), 'A and B only');

        $this->actAs('country_A');
        $this->assertCount(1, $this->ids($this->viaController(CountryAgency::class, 'constrainAgenciesToPortal', $this->fresh('agencies'))), 'A only');

        $this->actAs('region_empty');
        $this->assertSame([], $this->ids($this->viaController(RegionAgency::class, 'constrainAgenciesToPortal', $this->fresh('agencies'))), 'owns nothing: no row, never all');
    }

    /**
     * The hosts screens hand the hook a Grid\Model (the grid's own query builder), not an Eloquent builder: the
     * calls are recorded and replayed later. The same expression, old and new, must record the same rows.
     */
    private function replayedGridModelIds(string $who, ?string $class, ?string $method): array
    {
        $grid = new Grid(new User());
        $model = $grid->model();

        if ($class === null) {
            $query = $this->old($who, 'hosts');   // the old twin, written on the builder
        } else {
            $this->viaController($class, $method, $model);

            $query = User::query()->where('name', 'S3 host')->where('is_host', 1);
            foreach ((new \ReflectionProperty($model, 'queries'))->getValue($model) as $call) {
                $query->{$call['method']}(...$call['arguments']);
            }
        }

        return $this->ids($query);
    }

    public static function gridModelHostScreens(): array
    {
        return [
            'region hosts, region_AB' => ['region_AB', RegionAgencyUser::class],
            'region hosts, sub_region_AB' => ['sub_region_AB', RegionAgencyUser::class],
            'region hosts, region_empty' => ['region_empty', RegionAgencyUser::class],
            'country hosts, country_A' => ['country_A', CountryAgencyUser::class],
            'country hosts, sub_country_A' => ['sub_country_A', CountryAgencyUser::class],
            'country hosts, country_zero' => ['country_zero', CountryAgencyUser::class],
            'country hosts, country_null' => ['country_null', CountryAgencyUser::class],
        ];
    }

    #[DataProvider('gridModelHostScreens')]
    public function test_the_hosts_screens_constrain_a_real_grid_model_like_the_old_twin_did(string $who, string $class): void
    {
        $this->actAs($who);

        $new = $this->replayedGridModelIds($who, $class, 'constrainHostsToPortal');

        if (in_array($who, ['country_null', 'country_zero', 'region_empty'], true)) {
            // the measured, deliberate difference (see the NULL test below): a country account without a country fails closed
            $this->assertSame([], $new);

            return;
        }

        $this->assertSame($this->replayedGridModelIds($who, null, null), $new, $who);
    }

    public function test_a_host_in_country_zero_is_reached_by_no_tenant_account(): void
    {
        foreach (['region_AB', 'country_A'] as $who) {
            $this->actAs($who);
            $class = str_starts_with($who, 'region') ? RegionAgencyUser::class : CountryAgencyUser::class;
            $rows = $this->ids($this->viaController($class, 'constrainHostsToPortal', $this->fresh('hosts')));
            $zero = User::query()->where('name', 'S3 host')->where('country_id', 0)->pluck('id')->map(fn ($i) => (int) $i)->all();

            $this->assertSame([], array_values(array_intersect($rows, $zero)), "{$who} must not reach the country-0 host");
        }
    }

    public function test_measured_a_country_account_with_no_country_at_all_now_fails_closed(): void
    {
        // MEASURED, the one deliberate difference. Old: where('country_id', null) = "country_id IS NULL" - a country
        // account with NO country saw (and could act on) every agency / host that has no country either. New:
        // PortalScope reads such an account as [0] = "owns nothing" and constrain() must answer NO ROWS for it
        // (a real 1 = 0, not whereIn(col, [0]), which would still match country-0 hosts). The accounts on the
        // clients that have no country are only the system default country account, which never signs in.
        $this->actAs('country_null');

        $old = $this->ids($this->old('country_null', 'agencies'));
        $new = $this->ids($this->viaController(CountryAgency::class, 'constrainAgenciesToPortal', $this->fresh('agencies')));

        $this->assertCount(1, $old, 'measured: the old twin reached the one country-less agency');
        $this->assertSame([], $new, 'the new one reaches none');

        foreach ([[CountryCharger::class, 'constrainShippingAgenciesToPortal', 'shipping'], [CountryAgencyUser::class, 'constrainHostsToPortal', 'hosts']] as [$class, $method, $kind]) {
            $this->assertSame([], $this->ids($this->viaController($class, $method, $this->fresh($kind))), $method);
        }
    }

    public static function agencyGridScreens(): array
    {
        return [
            'region agencies, region_AB' => ['region_AB', RegionAgency::class],
            'region agencies, region_empty' => ['region_empty', RegionAgency::class],
            'country agencies, country_A' => ['country_A', CountryAgency::class],
            'country agencies, country_null' => ['country_null', CountryAgency::class],
        ];
    }

    /**
     * The agencies grid queues an orderByDesc on its model BEFORE it calls the hook (AgencyPortalTrait): the scope
     * has to cope with an order already queued, and select exactly what the old twin selected (fail-closed
     * accounts: no rows).
     */
    #[DataProvider('agencyGridScreens')]
    public function test_the_agencies_grid_applies_the_scope_after_an_order_was_queued(string $who, string $class): void
    {
        $this->actAs($who);

        $grid = new Grid(new Agency());
        $model = $grid->model();
        $model->orderByDesc('agencies.id');
        $this->viaController($class, 'constrainAgenciesToPortal', $model, ['agencies.country_id']);

        $query = Agency::query()->where('name', 'S3 agency');
        foreach ((new \ReflectionProperty($model, 'queries'))->getValue($model) as $call) {
            $query->{$call['method']}(...$call['arguments']);
        }

        $expected = in_array($who, ['region_empty', 'country_null'], true)
            ? []
            : $this->ids($this->old($who, 'agencies'));

        $actual = $this->ids($query);
        sort($actual);   // the grid's own descending order is queued first
        sort($expected);
        $this->assertSame($expected, $actual, $who);
    }
}
