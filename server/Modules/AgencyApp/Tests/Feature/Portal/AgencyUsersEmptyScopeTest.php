<?php

namespace Modules\AgencyApp\Tests\Feature\Portal;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Modules\AdminPositions\Tests\Concerns\CharacterizesPortalScreens;
use Tests\TestCase;

/**
 * #447 wave C (card #481): the hosts screen reads its scope from PortalScope for both portals, so an account that reaches no country
 * reaches no host - and never the hosts whose country_id is 0 (the column's default when no country was ever set). A region with no
 * countries, and a country manager with no country, see an empty list, get a 404 on every record route, and are offered no country.
 */
class AgencyUsersEmptyScopeTest extends TestCase
{
    use CharacterizesPortalScreens;
    use DatabaseTransactions;

    protected const FIXTURE = '';
    protected const WRITE_ENV = 'UNUSED';

    /** @var array<string, int> */
    private array $ids = [];

    protected function cacheSeed(): array
    {
        return ['host_agency' => 1];
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->cleanWorld();
        $slugs = ['browse-host', 'show-host', 'create-host', 'edit-host'];
        $this->seedWorld(['country' => $slugs, 'sub_country' => $slugs, 'region' => $slugs]);

        // an empty region and a country manager with no country
        $this->accounts['region_empty'] = $this->makeAccount(976040, 'region', 'region-empty', null, null, $this->adminRoleId('qa-ps-region'));
        DB::table('regions')->insert(['name' => 'QA-PS-REGION-EMPTY', 'manager_id' => 976040, 'created_at' => now(), 'updated_at' => now()]);
        $this->accounts['country_null'] = $this->makeAccount(976041, 'country', 'country-null', null, null, $this->adminRoleId('qa-ps-country'));
        \App\Models\Admin::flushAllCachedPermissions();

        foreach (['ZERO' => [971301, 0], 'NULL' => [971302, null], 'A' => [971303, self::COUNTRY_A]] as $label => [$id, $country]) {
            $this->ids[$label] = $id;
            User::factory()->create(['id' => $id, 'name' => 'QA-PS-HOST-' . $label]);
            DB::table('users')->where('id', $id)->update(['uid' => 940000000 + $id, 'country_id' => $country, 'is_host' => 1]);
        }
    }

    /** the guard's answer for one host, as a status */
    private function guard(string $controller, string $kind, string $label): int
    {
        $this->as($kind);
        $instance = new $controller();

        try {
            (new \ReflectionMethod($instance, 'authorizeUser'))->invoke($instance, $this->ids[$label]);

            return 200;
        } catch (HttpException $e) {
            return $e->getStatusCode();
        }
    }

    public function test_an_account_that_reaches_no_country_reaches_no_host_not_even_the_ones_with_country_zero(): void
    {
        $region = \Modules\AgencyApp\Http\Controllers\Admin\Screens\Portal\RegionPortalAgencyUserController::class;
        $country = \Modules\AgencyApp\Http\Controllers\Admin\Screens\Portal\CountryPortalAgencyUserController::class;

        foreach ([[$region, 'region_empty', '/region/ag/users'], [$country, 'country_null', '/country/ag/users']] as [$controller, $kind, $url]) {
            foreach (['ZERO', 'NULL', 'A'] as $label) {
                $this->assertSame(404, $this->guard($controller, $kind, $label), "{$kind}: the guard refuses {$label}");
                $this->assertSame(404, $this->as($kind)->get($url . '/' . $this->ids[$label])->getStatusCode(), "{$kind}: show {$label}");
            }

            $list = $this->page($this->as($kind)->get($url));
            $this->assertSame(200, $list['status'], $kind);
            $this->assertSame([], array_values(array_filter($list['names_in_order'], fn ($n) => str_starts_with($n, 'QA-PS-HOST-'))), "{$kind}: the list is empty");
        }
    }

    public function test_a_region_with_countries_reaches_only_the_hosts_of_those_countries(): void
    {
        $region = \Modules\AgencyApp\Http\Controllers\Admin\Screens\Portal\RegionPortalAgencyUserController::class;

        $this->assertSame(200, $this->guard($region, 'region', 'A'));
        $this->assertSame(404, $this->guard($region, 'region', 'ZERO'));
        $this->assertSame(404, $this->guard($region, 'region', 'NULL'));
    }

    public function test_the_region_is_offered_only_its_own_countries_and_an_empty_region_none(): void
    {
        $countriesOf = function (string $kind): array {
            $this->as($kind);
            $instance = new \Modules\AgencyApp\Http\Controllers\Admin\Screens\Portal\RegionPortalAgencyUserController();

            return (new \ReflectionMethod($instance, 'regionHostCountries'))->invoke($instance)->pluck('id')->map(fn ($i) => (int) $i)->all();
        };

        $this->assertSame([self::COUNTRY_A], $countriesOf('region'));
        $this->assertSame([], $countriesOf('region_empty'));
    }
}
