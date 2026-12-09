<?php

namespace Modules\AgencyApp\Tests\Feature\Admin;

use Modules\AgencyApp\Http\Controllers\Admin\AgencyController;
use Modules\AgencyApp\Http\Controllers\Admin\AppearChargerAgencyController;
use App\Models\Admin;
use Modules\AgencyApp\Entities\AgencyFreezeHistory;
use Encore\Admin\Facades\Admin as AdminFacade;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * voice-room/meow-live-backend#44: agencies.is_frozen had no audit trail.
 * Both inline-edit write paths (AgencyController for host agencies,
 * AppearChargerAgencyController for shipping agencies - the same `agencies`
 * table) now log one agency_freeze_histories row per ACTUAL toggle, never
 * per save.
 */
class AgencyFreezeHistoryTest extends TestCase
{
    use ProvisionsAdminRbac, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('The admin agency screen needs the MySQL schema.');
        }

        if (!\Illuminate\Support\Facades\Schema::hasTable('agency_freeze_histories')) {
            $this->markTestSkipped('agency_freeze_histories missing - run the #44 migration.');
        }
    }

    private function loginAsAdmin(): int
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'qa-44-admin-' . uniqid(), 'password' => bcrypt('x'),
            'name' => 'QA 44 Admin', 'type' => 'employee', 'country_id' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert([
            'role_id' => $this->adminRoleId('administrator'), 'user_id' => $id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        Auth::shouldUse('admin');
        AdminFacade::guard()->login(Admin::find($id));

        return $id;
    }

    private function insertAgency(int $type, bool $frozen = false): int
    {
        return (int) DB::table('agencies')->insertGetId([
            'name' => 'QA-44-' . uniqid(), 'app_owner_id' => null, 'type' => $type,
            'is_frozen' => $frozen, 'coins' => 0, 'status' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function sendInlineFreezeToggle(string $controllerClass, string $uri, int $id, bool $frozen): void
    {
        $request = \Illuminate\Http\Request::create($uri, 'PUT', [
            'is_frozen' => $frozen ? '1' : '0',
            '_edit_inline' => 'true',
        ]);
        $request->setRouteResolver(fn () => Route::getRoutes()->match($request));
        app()->instance('request', $request);

        app($controllerClass)->update($id);
    }

    // ==================================================================
    // AgencyController (host agencies)
    // ==================================================================

    public function test_agency_controller_logs_a_history_row_when_is_frozen_actually_changes(): void
    {
        $adminId = $this->loginAsAdmin();
        $agencyId = $this->insertAgency(type: 1, frozen: false);

        $this->sendInlineFreezeToggle(AgencyController::class, "/admin/agencies/{$agencyId}", $agencyId, true);

        $this->assertSame(1, (int) DB::table('agencies')->where('id', $agencyId)->value('is_frozen'));

        $row = AgencyFreezeHistory::where('agency_id', $agencyId)->latest('id')->first();
        $this->assertNotNull($row, 'a real is_frozen change must log a history row');
        $this->assertTrue((bool) $row->frozen);
        $this->assertSame($adminId, $row->admin_id);
    }

    public function test_agency_controller_logs_nothing_when_the_save_does_not_actually_change_is_frozen(): void
    {
        $this->loginAsAdmin();
        $agencyId = $this->insertAgency(type: 1, frozen: false);

        // Posting the SAME value already stored - not a real change.
        $this->sendInlineFreezeToggle(AgencyController::class, "/admin/agencies/{$agencyId}", $agencyId, false);

        $this->assertSame(
            0,
            AgencyFreezeHistory::where('agency_id', $agencyId)->count(),
            'a no-op save (same value already stored) must not log a history row'
        );
    }

    // ==================================================================
    // AppearChargerAgencyController (shipping agencies)
    // ==================================================================

    public function test_appear_charger_agency_controller_logs_a_history_row_when_is_frozen_actually_changes(): void
    {
        $adminId = $this->loginAsAdmin();
        $agencyId = $this->insertAgency(type: 2, frozen: false);

        $this->sendInlineFreezeToggle(AppearChargerAgencyController::class, "/admin/charge-agencies/{$agencyId}", $agencyId, true);

        $this->assertSame(1, (int) DB::table('agencies')->where('id', $agencyId)->value('is_frozen'));

        $row = AgencyFreezeHistory::where('agency_id', $agencyId)->latest('id')->first();
        $this->assertNotNull($row, 'a real is_frozen change must log a history row');
        $this->assertTrue((bool) $row->frozen);
        $this->assertSame($adminId, $row->admin_id);
    }

    public function test_appear_charger_agency_controller_logs_nothing_when_the_save_does_not_actually_change_is_frozen(): void
    {
        $this->loginAsAdmin();
        $agencyId = $this->insertAgency(type: 2, frozen: false);

        $this->sendInlineFreezeToggle(AppearChargerAgencyController::class, "/admin/charge-agencies/{$agencyId}", $agencyId, false);

        $this->assertSame(
            0,
            AgencyFreezeHistory::where('agency_id', $agencyId)->count(),
            'a no-op save (same value already stored) must not log a history row'
        );
    }
}
