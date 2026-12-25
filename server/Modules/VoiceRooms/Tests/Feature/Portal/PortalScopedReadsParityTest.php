<?php

namespace Modules\VoiceRooms\Tests\Feature\Portal;

use App\Admin\Controllers\Concerns\PortalScopedReads;
use App\Models\Admin;
use Modules\AgencyApp\Entities\Agency;
use Modules\VoiceRooms\Entities\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Portal scope plan, step 3: the read hooks (rooms, live rooms, BD agencies, dashboard) are answered once by
 * PortalScopedReads. Every twin controller still carries its own override of the same hooks; this proves, for a
 * country manager, a sub country account and a region manager, that each override returns exactly the rows the
 * shared default returns - so deleting the overrides changes nothing - and that the default never widens:
 * an empty territory shows nothing.
 */
#[Group('needs:AdminPositions')]
#[Group('needs:AgencyApp')]
class PortalScopedReadsParityTest extends TestCase
{
    use \Modules\VoiceRooms\Tests\Support\RequiresFeatures;
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    /** @var array<string, int> */
    private array $c = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireFeatures('AdminPositions', 'AgencyApp');

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->fail('needs the MySQL admin schema');
        }

        Cache::flush();
        Cache::put('host_agency', 1);
        config(['auth.defaults.guard' => 'admin']);
    }

    private function country(string $l): int
    {
        return $this->c[$l] = (int) DB::table('countries')->insertGetId([
            'name' => "PAR-{$l}-" . uniqid(), 'e_name' => "par{$l}" . uniqid(), 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function admin(array $attrs): Admin
    {
        return Admin::findOrFail(DB::table('admin_users')->insertGetId(array_merge([
            'email' => 'par_' . uniqid(), 'password' => bcrypt('x'), 'name' => 'par', 'created_at' => now(), 'updated_at' => now(),
        ], $attrs)));
    }

    /** one room + one agency + one user per country, labelled by country */
    private function data(): array
    {
        $rows = ['rooms' => [], 'agencies' => [], 'users' => []];
        foreach (['A', 'B', 'C'] as $l) {
            $uid = (int) DB::table('users')->insertGetId([
                'name' => "par-u-{$l}", 'uid' => random_int(10000000, 99999999), 'country_id' => $this->c[$l],
                'is_super_admin' => 0, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $rows['users'][$l] = $uid;
            $rows['rooms'][$l] = (int) DB::table('rooms')->insertGetId([
                'numid' => (string) random_int(10000000, 99999999), 'uid' => $uid, 'room_name' => "par-room-{$l}", 'created_at' => now(), 'updated_at' => now(),
            ]);
            $rows['agencies'][$l] = (int) DB::table('agencies')->insertGetId([
                'name' => "par-ag-{$l}", 'type' => 1, 'country_id' => $this->c[$l], 'is_frozen' => 0, 'coins' => 0, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return $rows;
    }

    private function signIn(Admin $a): void
    {
        $this->app['auth']->forgetGuards();
        session()->flush();
        $this->actingAs($a, 'admin');
    }

    private function invoke(object $o, string $method, ...$args)
    {
        $m = new \ReflectionMethod($o, $method);
        $m->setAccessible(true);

        return $m->invoke($o, ...$args);
    }

    /** the shared default, on its own */
    private function defaults(): object
    {
        return new class {
            use PortalScopedReads;
            use \Modules\VoiceRooms\Admin\Controllers\Concerns\ConstrainsRoomsToPortal;
        };
    }

    private function labelled(array $byLabel, \Closure $query): array
    {
        $ids = array_flip($byLabel);

        return collect($query()->pluck('id'))->map(fn ($i) => $ids[(int) $i] ?? null)->filter()->sort()->values()->all();
    }

    private function accounts(): array
    {
        $this->country('A');
        $this->country('B');
        $this->country('C');
        $this->country('D');

        $country = $this->admin(['type' => 'country', 'country_id' => $this->c['A']]);
        $sub = $this->admin(['type' => 'sub_country', 'country_id' => $this->c['A'], 'parent_id' => $country->id]);
        $region = $this->admin(['type' => 'region', 'country_id' => 0]);
        $regionId = DB::table('regions')->insertGetId(['name' => 'PAR-R-' . uniqid(), 'manager_id' => $region->id, 'created_at' => now(), 'updated_at' => now()]);
        foreach (['A', 'B'] as $l) {
            DB::table('region_countries')->insert(['region_id' => $regionId, 'country_id' => $this->c[$l], 'created_at' => now(), 'updated_at' => now()]);
        }
        $emptyRegion = $this->admin(['type' => 'region', 'country_id' => 0]);
        DB::table('regions')->insert(['name' => 'PAR-R0-' . uniqid(), 'manager_id' => $emptyRegion->id, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();

        return ['country' => $country, 'sub_country' => $sub, 'region' => $region, 'empty_region' => $emptyRegion];
    }

    /** @return array<string, array{0: class-string, 1: string}> */
    public static function roomControllers(): array
    {
        return [
            'country rooms' => [\Modules\VoiceRooms\Admin\Controllers\Screens\Portal\CountryPortalRoomController::class, 'country'],
            'region rooms' => [\Modules\VoiceRooms\Admin\Controllers\Screens\Portal\RegionPortalRoomController::class, 'region'],
        ];
    }

    /** @dataProvider roomControllers */
    public function test_room_hooks_return_the_same_rows_as_the_shared_default(string $class, string $kind): void
    {
        $accounts = $this->accounts();
        $d = $this->data();
        $default = $this->defaults();
        $controller = app($class);

        foreach ($kind === 'country' ? ['country', 'sub_country'] : ['region'] as $who) {
            $this->signIn($accounts[$who]);

            $lookup = fn ($o) => $this->labelled($d['rooms'], fn () => $this->invoke($o, 'constrainRoomsToPortal', Room::query()));
            $this->assertSame($lookup($controller), $lookup($default), "{$class} lookup, {$who}");

            $grid = fn ($o) => $this->labelled($d['rooms'], function () use ($o) {
                $q = Room::query();
                $this->invoke($o, 'constrainGridToPortalCountries', $q);

                return $q;
            });
            $this->assertSame($grid($controller), $grid($default), "{$class} grid, {$who}");
        }

        $this->signIn($accounts[$kind === 'country' ? 'country' : 'region']);
        $this->assertSame($kind === 'country' ? ['A'] : ['A', 'B'], $this->labelled($d['rooms'], fn () => $this->invoke($default, 'constrainRoomsToPortal', Room::query())));
    }

    /** @return array<string, array{0: class-string, 1: string}> */
    public static function bdAndHome(): array
    {
        return [
            'country bd' => [\Modules\Bd\Http\Controllers\Admin\Screens\Portal\CountryPortalBdController::class, 'country'],
            'region bd' => [\Modules\Bd\Http\Controllers\Admin\Screens\Portal\RegionPortalBdController::class, 'region'],
            'country home' => [\Modules\AdminPositions\Country\Http\Controllers\Portal\HomeController::class, 'country'],
            'region home' => [\Modules\AdminPositions\Region\Http\Controllers\HomeController::class, 'region'],
        ];
    }

    /** @dataProvider bdAndHome */
    public function test_bd_agency_and_dashboard_hooks_return_the_same_rows_as_the_shared_default(string $class, string $kind): void
    {
        $accounts = $this->accounts();
        $d = $this->data();
        $default = $this->defaults();
        $controller = app($class);
        $isBd = str_contains($class, 'BdController');

        foreach ($kind === 'country' ? ['country', 'sub_country'] : ['region'] as $who) {
            $this->signIn($accounts[$who]);

            if ($isBd) {
                $run = fn ($o) => $this->labelled($d['agencies'], fn () => $this->invoke($o, 'constrainAreaScope', Agency::query()));
                $this->assertSame($run($controller), $run($default), "{$class} agencies, {$who}");
            } else {
                $run = fn ($o) => $this->labelled($d['users'], fn () => $this->invoke($o, 'constrainAreaScope', User::query()));
                $this->assertSame($run($controller), $run($default), "{$class} dashboard, {$who}");
            }
        }
    }

    public function test_the_default_never_widens_an_empty_territory_and_a_platform_sees_all(): void
    {
        $accounts = $this->accounts();
        $d = $this->data();
        $default = $this->defaults();

        $this->signIn($accounts['empty_region']);
        $this->assertSame([], $this->labelled($d['rooms'], fn () => $this->invoke($default, 'constrainRoomsToPortal', Room::query())), 'an empty region saw rooms');
        $this->assertSame([], $this->labelled($d['agencies'], fn () => $this->invoke($default, 'constrainAreaScope', Agency::query())), 'an empty region saw agencies');
        $this->assertSame([], $this->labelled($d['users'], fn () => $this->invoke($default, 'constrainAreaScope', User::query())), 'an empty region saw users');

        $platform = $this->admin(['type' => 'employee', 'country_id' => 0]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $platform->id, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();
        $this->signIn($platform);
        $this->assertSame(['A', 'B', 'C'], $this->labelled($d['rooms'], fn () => $this->invoke($default, 'constrainRoomsToPortal', Room::query())));
        $this->assertSame(['A', 'B', 'C'], $this->labelled($d['users'], fn () => $this->invoke($default, 'constrainAreaScope', User::query())));
    }

    public function test_a_country_account_without_a_country_sees_nothing_not_the_null_country_rows(): void
    {
        $this->accounts();
        $d = $this->data();
        $orphan = $this->admin(['type' => 'sub_country', 'country_id' => null, 'parent_id' => null]);
        DB::table('users')->where('id', $d['users']['C'])->update(['country_id' => null]);

        $this->signIn($orphan);
        $default = $this->defaults();
        $this->assertSame([], $this->labelled($d['users'], fn () => $this->invoke($default, 'constrainAreaScope', User::query())), 'the no-country account saw the NULL-country rows');
    }

    public function test_the_dashboard_hook_honours_the_column_it_is_given(): void
    {
        $accounts = $this->accounts();
        $default = $this->defaults();
        $this->signIn($accounts['region']);

        $ids = fn ($q) => $q->whereIn('id', array_values($this->c))->pluck('id')->map(fn ($i) => (int) $i)->sort()->values()->all();
        $this->assertSame([$this->c['A'], $this->c['B']], $ids($this->invoke($default, 'constrainAreaScope', \Modules\Profile\PersonalData\Entities\Country::query(), 'id')), 'the scope was applied to another column');
    }
}
