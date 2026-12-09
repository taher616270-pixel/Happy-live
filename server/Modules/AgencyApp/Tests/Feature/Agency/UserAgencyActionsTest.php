<?php

namespace Modules\AgencyApp\Tests\Feature\Agency;

use App\Models\Admin;
use Modules\AgencyApp\Entities\UserTargetEarning;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Modules\AgencyApp\Http\Controllers\web\UserAgencyActionsController;
use Modules\AgencyApp\Tests\Concerns\BuildsHostWithTargetsWorld;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * A4-1 patch 2 (#1241): the two agency actions of a user's profile (kick from the agency, move to another one) live in the agencies
 * feature now, with the guards they had in Admin\UserController: the users screen's own grant or '*', the agency-owner refusal, and the
 * close-out of everything the old agency held (this month's target-earning row, the admin-job rows, the open join row) in ONE transaction.
 */
class UserAgencyActionsTest extends TestCase
{
    use BuildsHostWithTargetsWorld;
    use DatabaseTransactions;
    use ProvisionsAdminRbac;
    use \Tests\Concerns\IsolatesAppSettingsFile;

    private array $world;

    private int $other = 976101;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Cache::put('host_agency', 1);
        $this->backupAppSettingsFiles(json_encode(['make_rooms_top' => '0']));
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        $this->world = $this->buildHostWithTargetsWorld(976100);

        Schema::disableForeignKeyConstraints();
        DB::table('agencies')->insert([
            'id' => $this->other, 'name' => 'QA-A41P2-OTHER', 'type' => 1, 'country_id' => 0, 'app_owner_id' => null, 'coins' => 0, 'phone' => '4000976101',
            'phone_code' => '+20', 'status' => 1, 'is_frozen' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        Schema::enableForeignKeyConstraints();
    }

    protected function tearDown(): void
    {
        $this->restoreAppSettingsFiles();
        parent::tearDown();
    }

    private function employeeWith(array $slugs): Admin
    {
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-a41p2-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA a41p2',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('qa-a41p2-' . uniqid(), ['name' => 'qa-a41p2']);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($slugs as $slug) {
            $permissionId = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?: DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->updateOrInsert(['role_id' => $roleId, 'permission_id' => $permissionId], ['created_at' => now(), 'updated_at' => now()]);
        }
        Admin::flushAllCachedPermissions();

        return Admin::findOrFail($id);
    }

    private function hit(Admin $actor, string $action, int $userId, array $body = [])
    {
        return $this->actingAs($actor, 'admin')->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
            ->post("/admin/users/{$userId}/{$action}", $body);
    }

    private function host(): int
    {
        return $this->world['host']->id;
    }

    private function openJoinRows(int $userId, int $agencyId): int
    {
        return DB::table('users_joined_agencies')->where(['user_id' => $userId, 'agency_id' => $agencyId])->whereNull('leave_date')->count();
    }

    public function test_the_routes_are_served_by_the_agencies_feature_with_the_panel_group_middleware(): void
    {
        foreach (['kick-agency' => 'kickAgency', 'change-agency' => 'changeAgency'] as $uri => $method) {
            $route = Route::getRoutes()->match(\Illuminate\Http\Request::create("/admin/users/1/{$uri}", 'POST'));
            $this->assertSame(UserAgencyActionsController::class . '@' . $method, $route->getActionName());
            $this->assertSame('users.' . $uri, $route->getName());
            foreach (['web', 'admin', 'admin.rbac'] as $mw) {
                $this->assertContains($mw, $route->gatherMiddleware());
            }
        }
    }

    public function test_an_unrelated_or_wrong_screen_grant_is_refused_and_changes_nothing(): void
    {
        foreach (['kick-agency' => [], 'change-agency' => ['agency_id' => $this->other]] as $action => $body) {
            foreach ([['edit-rooms'], ['kick-agency-switch-free-users', 'chang-agency-switch-free-users'], ['edit-users']] as $slugs) {
                $this->hit($this->employeeWith($slugs), $action, $this->host(), $body)->assertStatus(403);
            }
        }

        $this->assertSame(976100, (int) DB::table('users')->where('id', $this->host())->value('agency_id'));
        $this->assertSame(1, $this->openJoinRows($this->host(), 976100));
    }

    public function test_each_action_needs_its_own_grant(): void
    {
        $this->hit($this->employeeWith(['kick-agency-switch-users']), 'change-agency', $this->host(), ['agency_id' => $this->other])->assertStatus(403);
        $this->hit($this->employeeWith(['chang-agency-switch-users']), 'kick-agency', $this->host())->assertStatus(403);
        $this->assertSame(976100, (int) DB::table('users')->where('id', $this->host())->value('agency_id'));
    }

    public function test_the_agency_owner_can_neither_be_kicked_nor_moved(): void
    {
        $owner = $this->world['owner']->id;
        $actor = $this->employeeWith(['*']);

        $this->hit($actor, 'kick-agency', $owner)->assertStatus(422);
        $this->hit($actor, 'change-agency', $owner, ['agency_id' => $this->other])->assertStatus(422);

        $this->assertSame(976100, (int) DB::table('users')->where('id', $owner)->value('agency_id'));
    }

    public function test_change_agency_closes_everything_the_old_agency_held_and_opens_the_new_membership(): void
    {
        $n = $this->earningNames();
        DB::table('agency_user_jobs')->insert(['agency_id' => 976100, 'user_id' => $this->host(), 'type' => 'requestManger', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame(0, (int) DB::table($n['user_table'])->where('user_id', $this->host())->where('is_finished', 1)->count(), 'the fixture must start with an open earning row');

        $actor = $this->employeeWith(['chang-agency-switch-users']);
        $this->hit($actor, 'change-agency', $this->host(), ['agency_id' => $this->other])
            ->assertOk()->assertJson(['status' => true]);

        $this->assertSame($this->other, (int) DB::table('users')->where('id', $this->host())->value('agency_id'));
        $earning = DB::table($n['user_table'])->where('user_id', $this->host())->where('user_agency_id', 976100)->first();
        $this->assertSame(1, (int) $earning->is_finished, 'this month earning row of the old agency must be closed');
        $this->assertSame(UserTargetEarning::CLOSED_BY_TRANSFERRED, $earning->closed_by);
        $this->assertSame(0, DB::table('agency_user_jobs')->where(['user_id' => $this->host(), 'agency_id' => 976100])->count(), 'the admin-job rows of the old agency must go');
        $this->assertSame(0, $this->openJoinRows($this->host(), 976100), 'the old membership must be closed');
        $this->assertSame('change agency by admin', DB::table('users_joined_agencies')->where(['user_id' => $this->host(), 'agency_id' => 976100])->value('status'));
        $this->assertSame(1, $this->openJoinRows($this->host(), $this->other), 'the new membership must be open');
        $this->assertSame($actor->id, (int) DB::table('users_joined_agencies')->where(['user_id' => $this->host(), 'agency_id' => 976100])->value('kicked_by_admin'), 'the closed row must name the admin who moved the user');
    }

    public function test_change_agency_is_one_unit_a_failure_after_the_close_out_leaves_the_old_agency_untouched(): void
    {
        $n = $this->earningNames();
        // the last write of the action is users.agency_id: a trigger-free way to fail it is a value the column refuses
        DB::statement('SET @a41p2 = 1');
        \App\Models\User::saving(function ($user) {
            if ($user->agency_id === $this->other) {
                throw new \RuntimeException('boom');
            }
        });

        try {
            $this->withoutExceptionHandling();
            $this->hit($this->employeeWith(['*']), 'change-agency', $this->host(), ['agency_id' => $this->other]);
            $this->fail('the injected failure must reach the test');
        } catch (\RuntimeException $e) {
            $this->assertSame('boom', $e->getMessage());
        }

        $this->assertSame(976100, (int) DB::table('users')->where('id', $this->host())->value('agency_id'));
        $this->assertSame(0, (int) DB::table($n['user_table'])->where('user_id', $this->host())->where('user_agency_id', 976100)->where('is_finished', 1)->count(), 'the close-out must roll back with the failed move');
        $this->assertSame(1, $this->openJoinRows($this->host(), 976100));
        $this->assertSame(0, $this->openJoinRows($this->host(), $this->other));
    }

    public function test_kick_agency_with_the_grant_removes_the_member(): void
    {
        $this->hit($this->employeeWith(['kick-agency-switch-users']), 'kick-agency', $this->host())->assertOk()->assertJson(['status' => true]);

        $this->assertSame(0, (int) DB::table('users')->where('id', $this->host())->value('agency_id'));
    }

    public function test_change_agency_finishes_the_old_agencys_gift_rows_of_that_member_and_no_other(): void
    {
        $row = fn (int $receiver, int $agency) => DB::table('gift_logs')->insertGetId([
            'giftId' => 0, 'giftName' => 'QA-UAA', 'roomowner_id' => 0, 'giftPrice' => 1, 'giftNum' => 1, 'sender_id' => 0, 'receiver_id' => $receiver,
            'agency_id' => $agency, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $mine = $row($this->host(), 976100);
        $inAnotherAgency = $row($this->host(), $this->other);
        $ownersRow = $row($this->world['owner']->id, 976100);

        $this->hit($this->employeeWith(['chang-agency-switch-users']), 'change-agency', $this->host(), ['agency_id' => $this->other])->assertOk();

        $finished = fn (int $id) => (int) DB::table('gift_logs')->where('id', $id)->value('is_finished');
        $this->assertSame([1, 0, 0], [$finished($mine), $finished($inAnotherAgency), $finished($ownersRow)], 'only the rows of this member in the agency he left are closed');
    }
}
