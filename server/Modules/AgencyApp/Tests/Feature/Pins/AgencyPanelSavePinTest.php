<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Tests\Feature\Pins;

use App\Models\Admin;
use App\Support\FeatureCalls;
use Encore\Admin\Facades\Admin as AdminFacade;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Http\Controllers\Admin\AgencyController as AdminAgencyController;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;
use Modules\AgencyApp\Tests\Concerns\ComparesToAPin;
use Tests\Concerns\ProvisionsAdminRbac;

/**
 * Card 0 of the agencies split (John's plan, 11-16): what the panel's agency form writes, before AgencyController is split. Three saves, and
 * after each the rows of every table the save touches for the agency and the people in it (the agency, the users' agency/role columns, the
 * stays, the freeze history), without their ids and times:
 *   create        a new host agency with an owner and a BD
 *   transfer      the full form gives the agency to another owner (the old one leaves, the new one comes in)
 *   inline freeze the grid's switch freezes the agency (is_frozen alone)
 */
final class AgencyPanelSavePinTest extends AgencyRegressionTestCase
{
    use ComparesToAPin;
    use ProvisionsAdminRbac;

    private int $adminId;

    private int $bdId = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::forever('host_agency', 1);
        // ids in ranges of their own (users 8xx,xxx,xxx, panel accounts 7xx,xxx,xxx), far from the agency's: the pin replaces ids by value,
        // and two tables' counters can reach the same number
        $this->adminId = (int) DB::table('admin_users')->insertGetId([
            'id' => random_int(700_000_000, 749_999_999),
            'email' => 'pin-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'pin admin', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $this->adminId, 'created_at' => now(), 'updated_at' => now()]);
        if (FeatureCalls::call('bd.installed', false)) {
            DB::table('admin_users')->where('type', 'bd')->where('default', 1)->update(['default' => 0]);
            $this->bdId = (int) DB::table('admin_users')->insertGetId([
                'id' => random_int(750_000_000, 799_999_999),
                'email' => null, 'password' => bcrypt('x'), 'name' => 'pin bd', 'type' => 'bd', 'default' => 0, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    private function user(string $name): int
    {
        return (int) DB::table('users')->insertGetId(['id' => random_int(800_000_000, 899_999_999), 'name' => $name, 'uid' => (string) random_int(70000000, 79999999), 'created_at' => now(), 'updated_at' => now()]);
    }

    private function asAdmin(): void
    {
        \Illuminate\Support\Facades\Auth::shouldUse('admin');
        AdminFacade::guard()->login(Admin::find($this->adminId));
    }

    /** the panel's own store(), as the form posts it (the BD-picker test drives it the same way) */
    private function create(array $data): mixed
    {
        $this->asAdmin();
        $request = \Illuminate\Http\Request::create('/admin/agencies', 'POST', $data);
        $request->setRouteResolver(fn () => \Illuminate\Support\Facades\Route::getRoutes()->match($request));
        app()->instance('request', $request);

        return app(AdminAgencyController::class)->store();
    }

    private function update(int $agencyId, array $data): mixed
    {
        $this->asAdmin();
        $request = \Illuminate\Http\Request::create('/admin/agencies/' . $agencyId, 'PUT', $data);
        $request->setRouteResolver(fn () => \Illuminate\Support\Facades\Route::getRoutes()->match($request));
        app()->instance('request', $request);

        return app(AdminAgencyController::class)->update($agencyId);
    }

    /** every row the save touches, without ids and times, in a fixed order */
    private function snapshot(int $agencyId, array $userIds): array
    {
        $drop = fn (object $row, array $keys) => array_diff_key((array) $row, array_flip($keys));
        $times = ['id', 'created_at', 'updated_at', 'deleted_at'];

        return [
            'agency' => $drop(DB::table('agencies')->where('id', $agencyId)->first(), array_merge($times, ['created_by', 'updated_by'])),
            // in the order the test names the people (their ids are random), each person's stays in the order they were written
            'users' => array_map(fn (int $id) => (array) DB::table('users')->where('id', $id)->first(['id', 'agency_id', 'type_user', 'is_host']), $userIds),
            'stays' => array_merge(...array_map(fn (int $id) => DB::table('users_joined_agencies')->where('user_id', $id)->orderBy('id')->get()
                ->map(fn ($r) => array_merge($drop($r, $times), ['join_date' => $r->join_date === null ? null : 'set', 'leave_date' => $r->leave_date === null ? null : 'set']))->all(), $userIds)),
            'freeze_history' => DB::table('agency_freeze_histories')->where('agency_id', $agencyId)->orderBy('id')->get(['agency_id', 'frozen', 'admin_id'])->map(fn ($r) => (array) $r)->all(),
        ];
    }

    public function test_create_transfer_and_inline_freeze_write_exactly_this(): void
    {
        $owner = $this->user('pin-owner');
        $next = $this->user('pin-next-owner');
        $name = 'pin-agency-' . uniqid();

        $created = $this->create(array_filter([
            'app_owner_id' => (string) $owner, 'name' => $name, 'status' => 1, 'phone' => '1012345678', 'phone_code' => '+20',
            'bd_id' => $this->bdId > 0 ? (string) $this->bdId : null,
        ], fn ($v) => $v !== null));
        $this->assertNotInstanceOf(\Throwable::class, $created);
        $agencyId = (int) DB::table('agencies')->where('name', $name)->value('id');
        $this->assertGreaterThan(0, $agencyId, 'the agency is created');

        $ids = [$agencyId => '{agency.id}', $owner => '{owner.id}', $next => '{next.id}', $this->adminId => '{admin.id}', $name => '{agency.name}'];
        if ($this->bdId > 0) {
            $ids[$this->bdId] = '{bd.id}';
        }
        $states = ['create' => $this->snapshot($agencyId, [$owner, $next])];

        $this->update($agencyId, array_filter([
            'app_owner_id' => (string) $next, 'name' => $name, 'status' => 1, 'phone' => '1012345678', 'phone_code' => '+20',
            'bd_id' => $this->bdId > 0 ? (string) $this->bdId : null, '_method' => 'PUT',
        ], fn ($v) => $v !== null));
        $states['transfer'] = $this->snapshot($agencyId, [$owner, $next]);

        // the grid's switch posts the column alone with _edit_inline (laravel-admin SwitchDisplay)
        $inline = $this->update($agencyId, ['is_frozen' => '1', '_edit_inline' => 'true', '_method' => 'PUT']);
        $this->assertNotInstanceOf(\Throwable::class, $inline);
        $states['inline_freeze'] = $this->snapshot($agencyId, [$owner, $next]);

        $this->assertMatchesPin('agency_panel_saves', $states, $ids);
    }
}
