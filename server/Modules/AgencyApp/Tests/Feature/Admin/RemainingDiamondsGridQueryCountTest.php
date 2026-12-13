<?php

namespace Modules\AgencyApp\Tests\Feature\Admin;

use App\Models\Admin;
use Modules\AgencyApp\Entities\RemainingDiamond;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * #1247: /admin/remaining-diamonds is listed as "not covered" by AdminEveryGridQueryCountTest because the sweep learns the wrong table from
 * the first count (translation_versions) and then dies on a duplicate key; the grid itself was never measured. Here it is: the page is loaded
 * with 20 and with 100 rows (each row a different user) and its query count must not grow with the rows (an N+1 costs 80 more).
 */
class RemainingDiamondsGridQueryCountTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private const NOISE = 2;

    private function administrator(): Admin
    {
        // RemainingDiamondsMiddleware answers a notice page, with no rows, while this setting is off
        DB::table('settings')->updateOrInsert(['key' => 'remaining_diamonds_action'], ['value' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-1247-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA 1247',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();

        return Admin::findOrFail($id);
    }

    private function seedRows(int $n): void
    {
        DB::table('remaining_diamonds')->delete();
        // every eager load of the grid ('user.country', 'user.senderLevel', 'user.receiverLevel') needs a real row to resolve, or a missing one costs no query and hides an N+1
        foreach ([1 => 1, 2 => 1] as $type => $level) {
            if (! DB::table('level_tiers')->where(['type' => $type, 'level' => $level])->exists()) {
                DB::table('level_tiers')->insert(['type' => $type, 'level' => $level, 'img' => '', 'exp' => 0, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
        $country = (int) DB::table('countries')->min('id');
        foreach (User::factory()->count($n)->create(['country_id' => $country, 'sender_level' => 1, 'received_level' => 1]) as $i => $user) {
            RemainingDiamond::create([
                'user_id' => $user->id, 'amount' => 10 + $i, 'type' => $i % 2 ? 'diamonds' : 'coins', 'remaining' => 5 + $i,
                'month' => 9, 'year' => 2026,
            ]);
        }
    }

    /** @return array{0:int,1:int} queries, table rows drawn */
    private function load(Admin $admin, int $perPage): array
    {
        Cache::flush();
        $this->actingAs($admin, 'admin')->get("/admin/remaining-diamonds?per_page={$perPage}")->assertOk(); // warm: caches, lazy singletons
        $queries = 0;
        DB::listen(function () use (&$queries) {
            $queries++;
        });
        $html = $this->actingAs($admin, 'admin')->get("/admin/remaining-diamonds?per_page={$perPage}")->assertOk()->getContent();

        return [$queries, substr_count($html, '<tr')];
    }

    public function test_the_query_count_of_the_grid_does_not_grow_with_its_rows(): void
    {
        $admin = $this->administrator();

        $this->seedRows(20);
        [$q20, $rows20] = $this->load($admin, 20);
        $this->seedRows(100);
        [$q100, $rows100] = $this->load($admin, 100);

        $this->assertGreaterThanOrEqual(40, $rows100 - $rows20, 'the page must really draw more rows, or the measure is vacuous');
        $this->assertLessThanOrEqual($q20 + self::NOISE, $q100, "queries grew from {$q20} (20 rows) to {$q100} (100 rows)");
    }
}
