<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * An administrator without a permission, asking for it with a pjax request (X-PJAX: the way the panel navigates and posts its forms), is refused with 403. The
 * vendor's Pjax middleware built the message of a failed response from the exception it carried with get_class(): a refusal that carries none was a TypeError,
 * and the person refused got a 500.
 */
final class PjaxDeniedAdminGetsA403Test extends TestCase
{
    use DatabaseTransactions, ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $roleId = $this->adminRoleId('qa-pjax-no-rights', ['name' => 'QA no rights', 'type' => 'admin']);
        $staff = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-pjax-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA pjax staff', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $staff, 'created_at' => now(), 'updated_at' => now()]);
        Cache::flush();
        $this->actingAs(Admin::findOrFail($staff), 'admin');
    }

    public function test_a_pjax_post_the_permission_check_refuses_is_a_403_not_a_500(): void
    {
        // a screen that asks Permission::check(...) itself, as the controllers of the features do: the staff member holds no such permission
        \Illuminate\Support\Facades\Route::middleware(config('admin.route.middleware'))->post('admin/zz-pjax-denied', function () {
            \Encore\Admin\Auth\Permission::check('qa-zz-pjax-denied');

            return response('served');
        });
        $this->app['router']->getRoutes()->refreshNameLookups();

        $response = $this->withHeaders(['X-PJAX' => 'true', 'X-PJAX-Container' => '#pjax-container'])->post('/admin/zz-pjax-denied');

        $this->assertSame(403, $response->getStatusCode(), 'refused as 403: ' . substr(strip_tags((string) $response->getContent()), 0, 300));
        $this->assertStringNotContainsString('served', (string) $response->getContent());
    }

    public function test_a_pjax_abort_403_stays_a_403_and_another_failure_keeps_the_vendor_redirect(): void
    {
        \Illuminate\Support\Facades\Route::middleware(config('admin.route.middleware'))->post('admin/zz-pjax-abort-403', fn () => abort(403, 'no'));
        \Illuminate\Support\Facades\Route::middleware(config('admin.route.middleware'))->post('admin/zz-pjax-abort-500', fn () => abort(500, 'broken'));
        $this->app['router']->getRoutes()->refreshNameLookups();
        $pjax = ['X-PJAX' => 'true', 'X-PJAX-Container' => '#pjax-container'];

        $this->withHeaders($pjax + ['Referer' => url('/admin/zz-pjax-abort-403')])->post('/admin/zz-pjax-abort-403')->assertStatus(403);
        $this->withHeaders($pjax)->post('/admin/zz-pjax-abort-500')->assertRedirect();
    }
}
