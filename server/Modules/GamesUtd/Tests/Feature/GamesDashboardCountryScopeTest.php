<?php

namespace Modules\GamesUtd\Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\GamesUtd\Services\GamesDashboardCards;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The games cards of the dashboard narrow by ?country_id= only with a plain whole id inside the signed-in account's
 * scope.
 */
final class GamesDashboardCountryScopeTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;
    use \Modules\GamesUtd\Tests\Support\RequiresFeatures;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config(['auth.defaults.guard' => 'admin']);
    }

    private function country(): int
    {
        return (int) DB::table('countries')->insertGetId([
            'name' => 'Country-' . uniqid(), 'e_name' => 'region admin ' . uniqid(), 'status' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** A region manager whose region holds exactly $countryIds, signed in. */
    private function regionActor(array $countryIds): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'region_admin_' . uniqid(), 'password' => bcrypt('x'), 'name' => 'region admin',
            'type' => 'region', 'country_id' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $actor = Admin::findOrFail($id);
        $regionId = DB::table('regions')->insertGetId([
            'name' => 'Region-' . uniqid(), 'manager_id' => $actor->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ($countryIds as $cid) {
            DB::table('region_countries')->insert(['region_id' => $regionId, 'country_id' => $cid, 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->actingAs($actor, 'admin');

        return $actor;
    }

    #[\PHPUnit\Framework\Attributes\Group('needs:AdminPositions')]
    public function test_the_game_statistics_country_override_only_takes_a_whole_id(): void
    {
        $this->requireFeatures('AdminPositions');
        $mine = $this->country();
        $theirs = $this->country();
        $this->regionActor([$mine]);
        $scope = function (?string $raw) {
            $m = new \ReflectionMethod(GamesDashboardCards::class, 'countryScope');
            $m->setAccessible(true);

            return $m->invoke(null, Request::create('/admin/x', 'GET', $raw === null ? [] : ['country_id' => $raw]));
        };

        $this->assertSame([$mine], $scope((string) $mine));
        $this->assertSame([0], $scope((string) $theirs), 'a country outside the scope narrows to nothing');

        foreach (["{$mine}abc", '0' . $mine, "{$mine}.0", "{$mine}.9", " {$mine}", "{$mine} ", "+{$mine}", "{$mine}e0", "{$mine}\n"] as $raw) {
            $this->assertSame([0], $scope($raw), 'a truncating id narrowed the scope: ' . json_encode($raw));
        }
    }
}
