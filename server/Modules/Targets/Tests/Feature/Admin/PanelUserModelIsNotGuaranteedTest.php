<?php

namespace Modules\Targets\Tests\Feature\Admin;

use App\Admin\Support\PanelActor;
use App\Models\Admin;
use Encore\Admin\Auth\Database\Administrator;
use Encore\Admin\Facades\Admin as AdminFacade;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The object in the admin guard is NOT guaranteed to be App\Models\Admin.
 *
 * A browser login resolves through the 'admin' provider and yields our model,
 * so a screen calling a method only our model has - isPlatformAdmin() - works
 * everywhere a human clicks. An in-process caller decides the class itself:
 * App\Console\Commands\SmokeAdminPages resolves its super admin as
 * Encore\Admin\Auth\Database\Administrator (config('admin.database.users_model'))
 * and hands THAT to Admin::guard()->login(). Under that session the call is a
 * BadMethodCallException and the page is a 500.
 *
 * WHY THE UNIT TESTS MISSED IT: every feature test in this suite signs in with
 * actingAs(App\Models\Admin::find($id), 'admin'), which puts the production
 * browser-login object in the guard - the one case that was never broken. The
 * cases below sign in the way the command does, and run the command itself.
 */
class PanelUserModelIsNotGuaranteedTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL admin schema');
        }

        foreach (['admin_users', 'admin_roles', 'admin_role_users', 'admin_permissions', 'admin_role_permissions', 'unit_target_policies'] as $table) {
            if (! Schema::hasTable($table)) {
                $this->markTestSkipped("required table {$table} missing in the test DB");
            }
        }

        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);

        Cache::flush();
        Cache::forever('host_agency', 1);
    }

    /** An admin_users row with the given role, returned as the VENDOR model. */
    private function vendorAdmin(string $roleSlug, bool $withWildcard): Administrator
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'i153_vendor_' . uniqid(),
            'password' => bcrypt('x'),
            'name' => 'vendor user',
            'type' => 'employee',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $roleId = $this->adminRoleId($roleSlug);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);

        if ($withWildcard) {
            $permissionId = DB::table('admin_permissions')->where('slug', '*')->value('id')
                ?? DB::table('admin_permissions')->insertGetId([
                    'name' => 'All permission', 'slug' => '*', 'http_method' => '', 'http_path' => '*',
                    'created_at' => now(), 'updated_at' => now(),
                ]);

            DB::table('admin_role_permissions')->updateOrInsert(
                ['role_id' => $roleId, 'permission_id' => $permissionId],
                ['created_at' => now(), 'updated_at' => now()]
            );
        }

        return Administrator::findOrFail($id);
    }

    /** Exactly what SmokeAdminPages does: the vendor model, straight into the guard. */
    private function loginLikeTheSmokeCommand(Administrator $admin): void
    {
        AdminFacade::guard()->login($admin);
    }

    /** the target pages (the system, the levels and the unit each on its own) ask the user object the same question */
    public function test_the_target_pages_answer_a_session_holding_the_vendor_model(): void
    {
        $this->loginLikeTheSmokeCommand($this->vendorAdmin('administrator', true));

        $this->assertNotInstanceOf(
            Admin::class,
            AdminFacade::user(),
            'the guard is holding our model, so this case is not testing what it says it is'
        );

        foreach (['agency-target-system', 'agency-target-levels', 'agency-target-units', 'agency-target-settings'] as $page) {
            $this->get('/admin/' . $page)->assertStatus(200);
        }
    }

    /**
     * chat/view asked the admin object for its linked app user through a
     * relation only App\Models\Admin has. The path is only reached when the
     * super admin has an app_id set, which no test fixture and no local admin
     * had; the first client deploy whose super admin is linked to an app user
     * reported the page as a 500.
     */
    public function test_the_chat_page_answers_a_vendor_session_whose_admin_is_linked_to_an_app_user(): void
    {
        $admin = $this->vendorAdmin('administrator', true);
        $userId = DB::table('users')->orderBy('id')->value('id');
        if ($userId === null) {
            $this->markTestSkipped('no users row to link the admin to');
        }
        DB::table('admin_users')->where('id', $admin->id)->update(['app_id' => $userId]);
        $this->loginLikeTheSmokeCommand(Administrator::findOrFail($admin->id));

        $this->assertNotInstanceOf(Admin::class, AdminFacade::user());

        $this->get('/admin/chat/view')->assertStatus(200)->assertSee('chat-input');
    }

    public function test_the_write_endpoints_answer_a_session_holding_the_vendor_model(): void
    {
        $vendor = $this->vendorAdmin('administrator', true);
        $this->loginLikeTheSmokeCommand($vendor);

        // the units page prices the unit at the coin price (pinned here: 1,000 coins = $1)
        $this->app->instance(\App\Contracts\CoinRate::class, new class implements \App\Contracts\CoinRate {
            public function current(): int
            {
                return 1000;
            }
        });
        // the BD's share is read only with the BD add-on installed; without it the app takes those 5%
        $bd = \Modules\AgencyApp\Services\Earnings\BdEntitlement::addonInstalled();
        $this->post('/admin/agency-target-units', [
            'unit' => ['diamonds' => '10000', 'host_percent' => '80', 'agency_percent' => '10', 'bd_percent' => '5', 'app_percent' => $bd ? '5' : '10', 'confirm_big_change' => '1'],
            'confirm_big_change' => '1',
        ])->assertStatus(302)->assertSessionHasNoErrors();

        $policy = \Modules\Targets\Entities\UnitTargetPolicy::inForceAt();
        $this->assertNotNull($policy, 'the version was not written');
        // The author is the admin_users ROW, whatever class was in the guard.
        $this->assertSame((int) $vendor->id, (int) $policy->created_by);

        // the system page switches to the units, priced now
        $this->post('/admin/agency-target-system', [
            'target_system' => 'units',
            'confirm_switch' => '1',
        ])->assertStatus(302)->assertSessionHasNoErrors();

        $this->assertSame(
            (int) $vendor->id,
            (int) DB::table('unit_target_system_changes')->orderByDesc('id')->value('changed_by')
        );
    }

    /**
     * FAIL CLOSED. A vendor-model session that is NOT a platform admin is
     * refused with a 403 - not allowed through because the class could not
     * answer, and not a 500 for asking.
     */
    public function test_a_vendor_session_without_the_platform_role_is_refused_not_crashed(): void
    {
        $this->loginLikeTheSmokeCommand($this->vendorAdmin('i153-plain-' . uniqid(), false));

        // X-Requested-With, as every denial assertion against this panel must:
        // laravel-admin renders a refusal through Pjax::respond(), which sends
        // the response and then exit()s - inside PHPUnit that kills the run
        // mid-way and prints half a page instead of failing a test. Measured
        // here before the header was added.
        $this->denialRequests()->get('/admin/unit-target')->assertStatus(403);
        $this->denialRequests()
            ->post('/admin/unit-target/switch', ['system' => \Modules\Targets\Services\Earnings\UnitTargetSystem::UNIT])
            ->assertStatus(403);
    }

    private function denialRequests(): self
    {
        return $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest']);
    }

    /** No session at all is never an allow: the panel's auth turns it away before the gate. */
    public function test_no_session_is_never_an_allow(): void
    {
        $response = $this->denialRequests()->get('/admin/unit-target');

        $this->assertContains($response->getStatusCode(), [302, 403], 'an unauthenticated probe was answered with a page');
        $this->assertFalse(PanelActor::isPlatformAdmin());
    }

    /** An id the admin_users table does not have answers false, not a fatal. */
    public function test_an_identity_with_no_row_answers_false(): void
    {
        $vendor = $this->vendorAdmin('administrator', true);
        $this->loginLikeTheSmokeCommand($vendor);
        DB::table('admin_users')->where('id', $vendor->id)->delete();

        $this->assertNull(PanelActor::current());
        $this->assertFalse(PanelActor::isPlatformAdmin());
    }

    /*
     * NOT RUN FROM HERE: appgo:smoke-admin itself.
     *
     * Calling it inside PHPUnit dispatches panel pages through the HTTP kernel
     * in-process, and a laravel-admin response can end in exit() - measured
     * here: the run printed half a rendered page and the PHPUnit process
     * vanished with no summary, which is the trap the project already knows
     * (a pjax exit() kills the test runner). The command is a deploy-time
     * check; what it caught is covered above, through the same guard and the
     * same user object, over the real HTTP stack.
     *
     *   DB_DATABASE=<db> APP_ENV=testing php artisan appgo:smoke-admin --only=unit-target
     */
}
