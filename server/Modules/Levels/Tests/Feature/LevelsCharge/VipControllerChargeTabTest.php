<?php

declare(strict_types=1);

namespace Modules\Levels\Tests\Feature\LevelsCharge;

use Modules\Levels\Admin\Controllers\VipController;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use App\Models\Admin;
use ReflectionMethod;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The "Appcharge" tab of the levels grid (VipController) is the levels-charge add-on's: pressed with the add-on installed it shows the
 * charge ladder (type 5); without it the tab is not offered and the grid shows the wealth ladder (type 2), never the charge one.
 * The tab keys are the ones the grid, the header and the form already used ('Appcharge', translated '__("AppCharge")').
 */
final class VipControllerChargeTabTest extends TestCase
{
    use ProvisionsAdminRbac, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-lc-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA lc',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleSlug = 'qa-lc-' . uniqid();
        $roleId = $this->adminRoleId($roleSlug, ['name' => $roleSlug]);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();
        $this->actingAs(Admin::findOrFail($id), 'admin');
        foreach ([1 => 100, 2 => 101, 5 => 105] as $type => $level) {
            DB::table('level_tiers')->where('type', $type)->where('level', $level)->delete();
        }
        DB::table('level_tiers')->insert([
            ['type' => 1, 'level' => 100, 'exp' => 900000000, 'img' => 'r.png'],
            ['type' => 2, 'level' => 101, 'exp' => 900000001, 'img' => 'w.png'],
            ['type' => 5, 'level' => 105, 'exp' => 900000005, 'img' => 'c.png'],
        ]);
    }

    private function grid(string $tab): \Encore\Admin\Grid
    {
        request()->merge(['tab' => $tab]);
        $m = new ReflectionMethod(VipController::class, 'grid');
        $m->setAccessible(true);

        return $m->invoke(new VipController());
    }

    /** @return list<int> the types of the rows the grid shows */
    private function typesShown(string $tab): array
    {
        $rows = $this->grid($tab)->model()->buildData(false);

        return array_values(array_unique(array_map(fn ($r) => (int) $r['type'], $rows->toArray())));
    }

    public function test_with_the_addon_the_charge_tab_shows_the_charge_ladder_and_is_offered(): void
    {
        if (! FeatureCalls::has('levels_charge.users_level')) {
            $this->markTestSkipped('needs the LevelsCharge addon installed');
        }

        $this->assertSame([5], $this->typesShown('Appcharge'));
        $this->assertStringContainsString('Appcharge', (string) $this->grid('Appsender')->renderHeader());
    }

    public function test_without_the_addon_the_charge_tab_is_not_offered_and_shows_no_charge_rows(): void
    {
        FeatureCalls::flush();

        $this->assertSame([2], $this->typesShown('Appcharge'), 'a stale ?tab=Appcharge falls back to the wealth ladder');
        $this->assertStringNotContainsString('Appcharge', (string) $this->grid('Appsender')->renderHeader());
    }

    public function test_the_other_tabs_are_not_touched_by_the_addon(): void
    {
        $this->assertSame([2], $this->typesShown('Appsender'));
        $this->assertSame([1], $this->typesShown('Appreceived'));
        FeatureCalls::flush();
        $this->assertSame([2], $this->typesShown('Appsender'));
        $this->assertSame([1], $this->typesShown('Appreceived'));
    }
}
