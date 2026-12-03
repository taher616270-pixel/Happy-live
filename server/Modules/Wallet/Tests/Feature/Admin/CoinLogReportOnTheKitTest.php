<?php

namespace Modules\Wallet\Tests\Feature\Admin;

use App\Models\Admin;
use App\Models\User;
use Encore\Admin\Facades\Admin as AdminFacade;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The charge (coin log) report on the kit: who bought as a kit badge, the status as a kit badge with its word (the old label() was handed
 * translated words as its styles, so an Arabic panel drew class="label label-مكتمل"), and the owner's name escaped - it is the user's own text.
 */
class CoinLogReportOnTheKitTest extends TestCase
{
    use \Modules\Wallet\Tests\Support\NeedsOtherFeatures;

    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    public function test_the_report_draws_kit_badges_and_escapes_the_owner(): void
    {
        $this->needs(['coin_logs']);
        $adminId = DB::table('admin_users')->insertGetId(['email' => 'qa-coin-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        $permissionId = DB::table('admin_permissions')->insertGetId(['name' => 'All ' . uniqid(), 'slug' => '*-' . uniqid(), 'http_method' => '', 'http_path' => '*', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_permissions')->insert(['role_id' => $this->adminRoleId('administrator'), 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
        Auth::shouldUse('admin');
        AdminFacade::guard()->login(Admin::find($adminId));
        Cache::flush();

        $userId = (int) DB::table('users')->insertGetId(['name' => '<img src=x onerror=alert(1)>QA-buyer', 'email' => 'qa-coin-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('coin_logs')->insert(['user_id' => $userId, 'user_type' => User::class, 'obtained_coins' => 500, 'method' => 'qa', 'status' => 1, 'trx' => 'QA-TRX-1', 'created_at' => now(), 'updated_at' => now()]);

        $html = $this->get(admin_url('coin-logs-reports'))->assertOk()->getContent();

        $this->assertStringContainsString('QA-TRX-1', $html);
        $this->assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;QA-buyer', $html, 'the owner is escaped');
        $this->assertStringNotContainsString('<img src=x onerror=alert(1)>', $html);
        $this->assertMatchesRegularExpression('#<span class="pnl-badge pnl-badge--success[^"]*">\s*(<i[^>]*></i>)?\s*' . preg_quote(__('completed'), '#') . '#', $html, 'the status is a kit badge with its word');
        $this->assertMatchesRegularExpression('#<span class="pnl-badge pnl-badge--success[^"]*">\s*' . preg_quote(__('User'), '#') . '#', $html, 'who bought is a kit badge');
        $this->assertStringNotContainsString('label label-', $html);
    }
}
