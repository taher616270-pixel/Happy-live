<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Tests\Feature\Regression;

use App\Models\Admin;
use App\Models\User;
use App\Support\FeatureCalls;
use Encore\Admin\Facades\Admin as AdminFacade;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AgencyApp\Http\Controllers\Admin\AgencyController as AdminAgencyController;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Mariam 11-17: the panel's save of an agency (AgencyController::update) takes the agency's row under lockForUpdate before the form's
 * saving logic runs, so two owner changes of one agency run one after the other: the second's lockForUpdate waits for the first to
 * commit, then reads the owner the first wrote. Nothing tested the lock. Here, right after the save's first read of the agency row (its
 * transaction open, nothing written), a second connection asks to share the row and must wait: a lock wait timeout is the proof the row
 * is held exclusively from the start.
 *
 * A committing class: the second connection sees only committed rows (an uncommitted fixture row would block it on its own and prove
 * nothing); tearDown takes them back.
 */
final class AgencyOwnerChangeHoldsTheAgencyRowTest extends TestCase
{
    use ProvisionsAdminRbac;

    /** @var list<int> */
    private array $users = [];

    /** @var list<int> */
    private array $admins = [];

    private int $agency = 0;

    protected function setUp(): void
    {
        parent::setUp();
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        Cache::flush();
        Cache::forever('host_agency', 1);
    }

    protected function tearDown(): void
    {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        DB::purge('agency_row_race');
        DB::table('users_joined_agencies')->whereIn('user_id', $this->users)->delete();
        DB::table('agency_join_requests')->whereIn('user_id', $this->users)->delete();
        if (Schema::hasTable('agency_freeze_histories')) {
            DB::table('agency_freeze_histories')->where('agency_id', $this->agency)->delete();
        }
        DB::table('users')->whereIn('id', $this->users)->delete();
        Schema::disableForeignKeyConstraints();
        DB::table('agencies')->where('id', $this->agency)->delete();
        Schema::enableForeignKeyConstraints();
        DB::table('admin_role_users')->whereIn('user_id', $this->admins)->delete();
        DB::table('admin_users')->whereIn('id', $this->admins)->delete();
        Cache::flush();
        parent::tearDown();
    }

    public function test_a_second_connection_waits_for_the_agency_row_while_the_owner_changes(): void
    {
        $owner = (int) User::factory()->create(['agency_id' => 0, 'type_user' => 1])->id;
        $next = (int) User::factory()->create(['agency_id' => 0, 'type_user' => 1])->id;
        $this->users = [$owner, $next];
        Schema::disableForeignKeyConstraints();
        $this->agency = (int) DB::table('agencies')->insertGetId([
            'name' => 'QA-OWNER-LOCK-' . uniqid(), 'type' => 1, 'country_id' => 0, 'app_owner_id' => $owner, 'coins' => 0,
            'phone' => (string) random_int(10000000, 99999999), 'phone_code' => '+20', 'status' => 1, 'is_frozen' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        Schema::enableForeignKeyConstraints();
        DB::table('users')->where('id', $owner)->update(['agency_id' => $this->agency, 'is_host' => 1]);
        DB::table('users_joined_agencies')->insert(['agency_id' => $this->agency, 'user_id' => $owner, 'type' => 1, 'join_date' => now()->startOfMonth(), 'created_at' => now(), 'updated_at' => now()]);
        $admin = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-owner-lock-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA OWNER LOCK', 'type' => 'employee', 'country_id' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->admins[] = $admin;
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $admin, 'created_at' => now(), 'updated_at' => now()]);
        $bd = [];
        if (FeatureCalls::call('bd.installed', false)) {
            $bdId = (int) DB::table('admin_users')->insertGetId(['email' => null, 'password' => bcrypt('x'), 'name' => 'QA OWNER LOCK BD', 'type' => 'bd', 'default' => 0, 'created_at' => now(), 'updated_at' => now()]);
            $this->admins[] = $bdId;
            $bd = ['bd_id' => (string) $bdId];
        }
        $this->assertSame(0, DB::transactionLevel(), 'the fixtures are committed');

        // the second connection: the same database, its own session, a 1 s lock wait
        config(['database.connections.agency_row_race' => config('database.connections.' . DB::getDefaultConnection())]);
        $other = DB::connection('agency_row_race');
        $other->statement('SET SESSION innodb_lock_wait_timeout = 1');

        $seen = null;
        DB::listen(function ($query) use (&$seen, $other) {
            if ($seen !== null || $query->connectionName === 'agency_row_race') {
                return;
            }
            // the save's first read of the agency row, in its transaction, before anything is written (a write that names the agency,
            // users.agency_id say, takes a shared lock on the row through its foreign key, and would make a writer wait on its own): a
            // reader that shares the row is refused only by the update's own exclusive lock
            if (preg_match('/^select \* from `agencies` where `id` = \?/i', $query->sql) === 1 && DB::transactionLevel() > 0) {
                try {
                    $other->select('select `id` from `agencies` where `id` = ? lock in share mode', [$this->agency]);
                    $seen = 'the second connection read the agency row under a shared lock';
                } catch (\Illuminate\Database\QueryException $e) {
                    $seen = str_contains($e->getMessage(), 'Lock wait timeout') ? 'waited' : 'error: ' . $e->getMessage();
                }
            }
        });

        \Illuminate\Support\Facades\Auth::shouldUse('admin');
        AdminFacade::guard()->login(Admin::find($admin));
        $data = ['app_owner_id' => (string) $next, 'name' => 'QA-OWNER-LOCK', 'status' => 1, 'phone' => '30' . $this->agency, 'phone_code' => '+20', '_method' => 'PUT'] + $bd;
        $request = \Illuminate\Http\Request::create('/admin/agencies/' . $this->agency, 'PUT', $data);
        $request->setRouteResolver(fn () => \Illuminate\Support\Facades\Route::getRoutes()->match($request));
        app()->instance('request', $request);
        app(AdminAgencyController::class)->update($this->agency);

        $this->assertSame('waited', $seen, 'while the owner changes, the agency row is held: a second change waits for it');
        $this->assertSame($next, (int) DB::table('agencies')->where('id', $this->agency)->value('app_owner_id'), 'the change itself went through');
    }
}
