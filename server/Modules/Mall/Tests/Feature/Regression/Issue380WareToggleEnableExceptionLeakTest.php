<?php

namespace Modules\Mall\Tests\Feature\Regression;

use App\Models\Admin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Mall\Admin\Controllers\WareController;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * backend issue #380: WareController::toggleEnable must not hand an internal exception's text to the admin.
 * Both cases force a real exception (no source-text checks): a missing ware raises nothing and answers 404,
 * and a real QueryException (the wares table renamed away for the call, restored in a finally) answers the
 * generic message while the detail goes to the log only.
 */
class Issue380WareToggleEnableExceptionLeakTest extends TestCase
{
    use \Modules\Mall\Tests\Support\RequiresFeatures;
    use ProvisionsAdminRbac;

    protected array $needsFeatures = ['Mall'];

    private function actingAsStarAdmin(): void
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'qa-380-ware-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA-380-WARE',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('qa-380-ware-role-' . uniqid(), ['name' => 'qa-380-ware-role-' . uniqid()]);
        $permId = DB::table('admin_permissions')->where('slug', '*')->value('id')
            ?: DB::table('admin_permissions')->insertGetId([
                'name' => 'qa-380-ware-all-' . uniqid(), 'slug' => '*',
                'http_method' => '', 'http_path' => '*',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permId]);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId]);

        $admin = Admin::find($adminId);
        auth('admin')->login($admin);
        Auth::login($admin);
    }

    private function withTableBroken(string $table, callable $callback)
    {
        $tmp = $table . '_qa380_' . uniqid();
        DB::statement("RENAME TABLE {$table} TO {$tmp}");
        try {
            return $callback();
        } finally {
            DB::statement("RENAME TABLE {$tmp} TO {$table}");
        }
    }

    public function test_toggle_enable_reports_a_missing_ware_cleanly(): void
    {
        $this->actingAsStarAdmin();
        $response = (new WareController())->toggleEnable(999999999, Request::create('/', 'POST', ['enable' => '1']));
        $body = json_decode($response->getContent(), true);

        $this->assertStringNotContainsString('No query results for model', $body['message']);
        $this->assertStringNotContainsString('Modules\Mall\Models\Ware', $body['message']);
        $this->assertSame(404, $response->getStatusCode());
    }

    public function test_toggle_enable_hides_a_real_internal_failure(): void
    {
        $this->actingAsStarAdmin();
        Log::spy();

        $response = $this->withTableBroken(
            'wares',
            fn () => (new WareController())->toggleEnable(1, Request::create('/', 'POST', ['enable' => '1']))
        );
        $body = json_decode($response->getContent(), true);

        $this->assertStringNotContainsString('wares', $body['message']);
        $this->assertSame(__('api_responses.something_went_wrong'), $body['message']);
        $this->assertSame(500, $response->getStatusCode());

        Log::shouldHaveReceived('error')
            ->once()
            ->withArgs(fn (string $logged, array $ctx) => $logged === 'WareController::toggleEnable failed'
                && str_contains($ctx['error'] ?? '', 'wares'));
    }
}
