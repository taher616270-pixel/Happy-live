<?php

namespace Modules\AgencyApp\Tests\Feature\Security;

use Modules\AgencyApp\Http\Controllers\Admin\AppearChargerAgencyController as AdminShip;
use App\Models\Admin;
use Encore\Admin\Facades\Admin as AdminFacade;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Http\Controllers\web\RequestAgencyController as AdminReq;
use Modules\AgencyApp\Http\Controllers\Admin\Screens\Portal\CountryPortalAppearChargerAgencyController as CountryShip;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * voice-room/meow-live-backend#139, reproduced from the review probes
 * (adam136\AdamProbe136Test.php).
 *
 *  1) Shipping-agency forms carried hidden `is_frozen` and `type` fields, so any
 *     PUT could unfreeze a frozen shipping agency or turn it into a host agency
 *     (its balance with it), and a POST could create a host agency from the
 *     shipping screen. Freezing belongs to the grid switch and its permission.
 *  2) Deleting an admin whose app_id is NULL matched
 *     where('agency_manger_id', null) = IS NULL and handed every unmanaged
 *     agency to the system default manager, then died on the log insert with
 *     the writes already made.
 *  3) The country portal's pending-request edit form carried status,
 *     app_owner_id, target_usd and friends: one PUT accepted a request for
 *     another owner at any target, skipping AcceptAgencyAction entirely.
 */
class AgencyFormsTakeNoStateFromTheRequestTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private function insertAdmin(array $a): int
    {
        return DB::table('admin_users')->insertGetId(array_merge([
            'email' => 'nour139-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'nour',
            'created_at' => now(), 'updated_at' => now(),
        ], $a));
    }

    private function user(?int $country = null): int
    {
        return DB::table('users')->insertGetId([
            'name' => 'nour-u-' . uniqid(), 'uid' => random_int(1000000, 9999999), 'country_id' => $country,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function country(): int
    {
        return DB::table('countries')->insertGetId(['name' => 'nour-c-' . uniqid(), 'created_at' => now(), 'updated_at' => now()]);
    }

    private function login(string $type, array $a = [], bool $administrator = true): int
    {
        $id = $this->insertAdmin(array_merge(['type' => $type], $a));

        if ($administrator) {
            DB::table('admin_role_users')->insert([
                'role_id' => $this->adminRoleId('administrator'), 'user_id' => $id,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        \Illuminate\Support\Facades\Auth::shouldUse('admin');
        AdminFacade::guard()->login(Admin::find($id));

        return $id;
    }

    private function drive(string $method, string $uri, array $data, callable $action)
    {
        $request = \Illuminate\Http\Request::create($uri, $method, $data);
        $request->setRouteResolver(fn () => \Illuminate\Support\Facades\Route::getRoutes()->match($request));
        app()->instance('request', $request);

        try {
            return $action();
        } catch (\Throwable $e) {
            return $e;
        }
    }

    private function row(int $id): object
    {
        return DB::table('agencies')->where('id', $id)
            ->first(['id', 'type', 'is_frozen', 'status', 'app_owner_id', 'target_usd', 'old_usd', 'name', 'agency_manger_id']);
    }

    private function shipping(array $a = []): int
    {
        return DB::table('agencies')->insertGetId(array_merge([
            'name' => 'nour-ship-' . uniqid(), 'type' => 2, 'coins' => 500, 'is_frozen' => 1, 'status' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ], $a));
    }

    // ------------------------------------------------------------ 1) shipping

    public function test_admin_shipping_edit_cannot_unfreeze_or_retype(): void
    {
        $this->login('admin');
        $owner = $this->user();
        $id = $this->shipping(['app_owner_id' => $owner]);

        $this->drive('PUT', '/admin/charge-agencies/' . $id,
            ['app_owner_id' => (string) $owner, 'name' => 'nour-renamed', 'type' => '1', 'is_frozen' => '0', 'status' => 'on'],
            fn () => app(AdminShip::class)->update($id));

        $row = $this->row($id);
        $this->assertSame(2, (int) $row->type, 'a shipping agency must stay a shipping agency');
        $this->assertSame(1, (int) $row->is_frozen, 'the edit form must not unfreeze');
    }

    public function test_country_shipping_edit_cannot_unfreeze_or_retype(): void
    {
        $country = $this->country();
        $this->login('country', ['country_id' => $country]);
        $owner = $this->user($country);
        $id = $this->shipping(['app_owner_id' => $owner, 'country_id' => $country]);

        $this->drive('PUT', '/country/charge-agencies/' . $id,
            ['app_owner_id' => (string) $owner, 'name' => 'nour-renamed', 'is_frozen' => '0', 'type' => '1'],
            fn () => app(CountryShip::class)->update($id));

        $row = $this->row($id);
        $this->assertSame(2, (int) $row->type);
        $this->assertSame(1, (int) $row->is_frozen);
    }

    public function test_platform_shipping_create_is_always_a_shipping_agency(): void
    {
        $country = $this->country();
        $this->login('employee');
        $owner = $this->user($country);
        $name = 'nour-ship-store-' . uniqid();

        $this->drive('POST', '/admin/charge-agencies',
            ['app_owner_id' => (string) $owner, 'name' => $name, 'type' => '1', 'is_frozen' => '1', 'country_id' => (string) $country],
            fn () => app(AdminShip::class)->store());

        $row = DB::table('agencies')->where('name', $name)->first(['type', 'is_frozen']);
        $this->assertNotNull($row, 'the shipping agency must still be created');
        $this->assertSame(2, (int) $row->type, 'POST type=1 must not create a host agency');
        $this->assertSame(0, (int) $row->is_frozen, 'a new agency is not created frozen from the request');
    }

    /**
     * The country portal no longer freezes a charge agency, even for a manager holding the switch (owner 2026-11-05, Hesham's regions spec
     * 1112 section 2: the admin's alone; the admin's own switch is test_admin_grid_switch_still_freezes below).
     */
    public function test_the_country_grid_switch_is_refused_even_for_a_permitted_manager(): void
    {
        $country = $this->country();
        $this->login('country', ['country_id' => $country]);
        $owner = $this->user($country);
        $id = $this->shipping(['app_owner_id' => $owner, 'country_id' => $country, 'is_frozen' => 0]);

        $result = $this->drive('PUT', '/country/charge-agencies/' . $id, ['is_frozen' => '1', '_edit_inline' => 'true'],
            fn () => app(CountryShip::class)->update($id));

        $this->assertInstanceOf(\Symfony\Component\HttpKernel\Exception\HttpException::class, $result);
        $this->assertSame(403, $result->getStatusCode());
        $this->assertSame(0, (int) $this->row($id)->is_frozen, 'the country froze a charge agency');
        $this->assertSame(2, (int) $this->row($id)->type);
    }

    public function test_admin_grid_switch_still_freezes(): void
    {
        $this->login('admin');
        $id = $this->shipping(['app_owner_id' => $this->user(), 'is_frozen' => 0]);

        $this->drive('PUT', '/admin/charge-agencies/' . $id, ['is_frozen' => '1', '_edit_inline' => 'true'],
            fn () => app(AdminShip::class)->update($id));

        $this->assertSame(1, (int) $this->row($id)->is_frozen);
    }

    public function test_the_grid_switch_is_refused_without_the_switch_permission(): void
    {
        $country = $this->country();
        $managerId = $this->login('country', ['country_id' => $country], administrator: false);
        $roleId = $this->adminRoleId('nour139-edit-only-' . uniqid());
        foreach (['edit-shipping-agency', 'browse-shipping-agency'] as $slug) {
            $perm = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?: DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'http_method' => '', 'http_path' => '', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $perm, 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $managerId, 'created_at' => now(), 'updated_at' => now()]);
        Admin::forgetCachedPermissionsFor($managerId);
        AdminFacade::guard()->login(Admin::find($managerId));

        $id = $this->shipping(['app_owner_id' => $this->user($country), 'country_id' => $country, 'is_frozen' => 1]);

        $this->drive('PUT', '/country/charge-agencies/' . $id, ['is_frozen' => '0', '_edit_inline' => 'true'],
            fn () => app(CountryShip::class)->update($id));

        $this->assertSame(1, (int) $this->row($id)->is_frozen, 'an edit-only manager must not unfreeze through the switch request');
    }

    /**
     * #139 review: the switch shape on store() matched the freeze branch too,
     * so saving() returned before owner/country and an empty shipping agency
     * was created.
     */
    public function test_the_switch_shape_posted_to_store_creates_nothing(): void
    {
        $country = $this->country();
        $this->login('country', ['country_id' => $country]);
        $before = (int) DB::table('agencies')->max('id');

        $this->drive('POST', '/country/charge-agencies', ['is_frozen' => '0', '_edit_inline' => 'true'],
            fn () => app(CountryShip::class)->store());

        $this->login('admin');
        $this->drive('POST', '/admin/charge-agencies', ['is_frozen' => '0', '_edit_inline' => 'true'],
            fn () => app(AdminShip::class)->store());

        $this->assertFalse(DB::table('agencies')->where('id', '>', $before)->exists(), 'no orphan shipping agency');
    }

    public function test_request_agency_screens_have_no_create_or_store_route(): void
    {
        foreach (['admin/request-agencies', 'admin/request-agencies-filteration'] as $uri) {
            foreach ([['POST', $uri], ['GET', $uri . '/create']] as [$method, $path]) {
                $matched = null;
                try {
                    $matched = \Illuminate\Support\Facades\Route::getRoutes()->match(\Illuminate\Http\Request::create('/' . $path, $method));
                } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
                }

                $action = $matched?->getActionMethod();
                $this->assertNotContains($action, ['store', 'create'], "{$method} /{$path} must not reach {$action}: acceptance is AcceptAgencyAction only");
            }
        }
    }

    // ------------------------------------------------------ 2) admin deletion

    public function test_deleting_an_admin_without_app_id_hands_no_agency_to_the_default_manager(): void
    {
        $this->login('admin');
        $default = $this->user();
        DB::table('configs')->updateOrInsert(['name' => 'system_default_manger'], ['value' => (string) DB::table('users')->where('id', $default)->value('uid')]);
        $unmanaged = DB::table('agencies')->insertGetId(['name' => 'nour-unmanaged', 'type' => 1, 'coins' => 0, 'is_frozen' => 0, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);

        $victim = $this->insertAdmin(['type' => 'employee', 'app_id' => null]);

        $thrown = null;
        try {
            Admin::find($victim)->delete();
        } catch (\Throwable $e) {
            $thrown = $e;
        }

        $this->assertNull($thrown, $thrown ? get_class($thrown) . ': ' . $thrown->getMessage() : '');
        $this->assertNull($this->row($unmanaged)->agency_manger_id, 'an unmanaged agency must stay unmanaged');
        $this->assertSame(0, DB::table('agencies')->where('agency_manger_id', $default)->count());
        // Admin::find(), not a raw DB::table() read: a37f13c0 (#8) made
        // Admin/Administrator really soft-delete, so the row still exists in
        // admin_users with deleted_at set - Eloquent's own SoftDeletingScope
        // (the same one Admin::guard() relies on at login) is what actually
        // answers "is this account still usable", not raw row presence.
        $this->assertNull(Admin::find($victim), 'the admin is still deleted');
    }

    /**
     * The other half of the same hook, rewritten for the owner decision of
     * 2026-09-18 (#100): agency_manger_id is the agency's OWNER, so deleting a
     * panel account hands their agencies to NOBODY. It used to hand the
     * agency's wallet and payroll to the `system_default_manger` user - a
     * stranger to that agency - as a side effect of a panel row being deleted.
     */
    public function test_deleting_a_manager_hands_their_agencies_to_nobody(): void
    {
        $this->login('admin');
        $default = $this->user();
        DB::table('configs')->updateOrInsert(['name' => 'system_default_manger'], ['value' => (string) DB::table('users')->where('id', $default)->value('uid')]);
        $ownerUser = $this->user();
        $managed = DB::table('agencies')->insertGetId(['name' => 'nour-managed', 'type' => 1, 'coins' => 0, 'is_frozen' => 0, 'status' => 1, 'app_owner_id' => $ownerUser, 'agency_manger_id' => $ownerUser, 'created_at' => now(), 'updated_at' => now()]);
        $victim = $this->insertAdmin(['type' => 'employee', 'app_id' => (string) $ownerUser]);

        Admin::find($victim)->delete();

        $this->assertSame($ownerUser, (int) $this->row($managed)->agency_manger_id, 'the owner keeps their own agency');
        $this->assertSame(0, DB::table('agencies')->where('agency_manger_id', $default)->count());
    }

    // -------------------------------------------------- 3) pending requests

    private function pendingRequest(int $owner, int $bd): int
    {
        return DB::table('agencies')->insertGetId([
            'name' => 'nour-req', 'type' => 1, 'coins' => 0, 'is_frozen' => 0, 'status' => 0,
            'app_owner_id' => $owner, 'bd_id' => $bd, 'target_usd' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function assertRequestUntouched(int $id, int $owner): void
    {
        $row = $this->row($id);
        $this->assertSame(0, (int) $row->status, 'acceptance only through AcceptAgencyAction');
        $this->assertSame($owner, (int) $row->app_owner_id, 'the owner is not taken from the form');
        $this->assertSame(0.0, (float) $row->target_usd, 'no money field from the form');
    }

    public function test_admin_request_edit_cannot_accept_reassign_or_set_money(): void
    {
        $manager = $this->login('admin');
        $owner = $this->user();
        $id = $this->pendingRequest($owner, $manager);

        $this->drive('PUT', '/admin/request-agencies/' . $id,
            ['name' => 'nour-req-renamed', 'status' => 'on', 'app_owner_id' => (string) $this->user(), 'target_usd' => '99999'],
            fn () => app(AdminReq::class)->update($id));

        $this->assertRequestUntouched($id, $owner);
        $this->assertSame('nour-req-renamed', $this->row($id)->name, 'descriptive fields still save');
    }

    public function test_the_request_forms_carry_only_descriptive_fields(): void
    {
        foreach ([AdminReq::class, \Modules\AgencyApp\Http\Controllers\web\RequestAgencyFilterationController::class] as $class) {
            $route = (new \Illuminate\Routing\Route(['GET'], 'x', []))->name('admin.request.edit');
            request()->setRouteResolver(fn () => $route);

            $method = new \ReflectionMethod($class, 'form');
            $method->setAccessible(true);
            $columns = array_map(fn ($f) => $f->column(), $method->invoke(app($class))->builder()->fields()->all());

            foreach (['status', 'app_owner_id', 'owner_id', 'target_usd', 'old_usd', 'target_token_usd', 'password', 'agency_dash_manger_id', 'Shipping_agency', 'Host_agency'] as $forbidden) {
                $this->assertNotContains($forbidden, $columns, "{$class} must not edit {$forbidden}");
            }
        }
    }
}
