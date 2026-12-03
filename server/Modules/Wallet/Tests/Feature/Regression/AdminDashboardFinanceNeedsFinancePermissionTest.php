<?php

namespace Modules\Wallet\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use App\Models\Admin;
use Illuminate\Support\Facades\DB;

/**
 * #506: /admin/dashboard/finance/{cards,tables,chart} and /admin/dashboard/wallet-logs/ajax answered any staff member - a role
 * holding only browse-exchange read the salary totals, the latest payments and withdrawals and the wallet log. They are gated
 * (through CachesDashboardEndpoints::authorizeDashboardAction) on the permissions the money menu uses: browse-reports for the
 * cards / tables / chart, browse-core-wallet-transactions for the wallet log. The platform account ('*') passes, the other
 * statistics endpoints are not gated by this, and the portals' dashboards are untouched.
 */
class AdminDashboardFinanceNeedsFinancePermissionTest extends RegressionTestCase
{
    use \Modules\Wallet\Tests\Support\NeedsOtherFeatures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->needs(['users.country_id', 'admin_users.country_id']);
    }

    private const FINANCE = ['/admin/dashboard/finance/cards', '/admin/dashboard/finance/tables', '/admin/dashboard/finance/chart'];
    private const WALLET = '/admin/dashboard/wallet-logs/ajax';

    /** #507: the dashboard's own statistics (not the money, not the game tab) */
    private const STATISTICS = [
        '/admin/statistics/top-users-data', '/admin/statistics/comparison-user-signup',
        '/admin/statistics/agency-target',
        '/admin/statistics/top-sender', '/admin/statistics/top-receiver', '/admin/statistics/comparison-agencies-target',
        '/admin/statistics/agency-stats', '/admin/statistics/bd-stats', '/admin/statistics/stats-data',
        '/admin/statistics/top-followers', '/admin/statistics/peak-hours',
        '/admin/statistics/top-users-visits', '/admin/statistics/users-online-stats',
    ];

    private function staff(array $slugs): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'fin-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'FIN', 'type' => 'employee', 'country_id' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('fin-' . uniqid(), ['name' => 'FIN staff']);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($slugs as $slug) {
            $pid = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?: DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'http_method' => '', 'http_path' => '', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $pid, 'created_at' => now(), 'updated_at' => now()]);
        }
        Admin::flushAllCachedPermissions();

        $admin = Admin::findOrFail($id);
        $this->actingAs($admin, 'admin');

        return $admin;
    }

    private function statusOf(string $url): int
    {
        return $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])->get($url)->getStatusCode();
    }

    public function test_staff_without_a_finance_permission_get_403_on_every_money_endpoint(): void
    {
        $this->staff(['browse-exchange']);

        foreach (array_merge(self::FINANCE, [self::WALLET]) as $url) {
            $this->assertSame(403, $this->statusOf($url), "{$url} answered a staff member with only browse-exchange");
        }

        // even the dashboard's own permission does not open the money
        $this->staff(['browse-dashboard']);
        foreach (array_merge(self::FINANCE, [self::WALLET]) as $url) {
            $this->assertSame(403, $this->statusOf($url), "{$url} answered a browse-dashboard-only staff member");
        }

        // and the two are separate: the reports permission does not open the wallet log, the wallet one not the cards
        $this->staff(['browse-reports']);
        $this->assertSame(403, $this->statusOf(self::WALLET));
        $this->staff(['browse-core-wallet-transactions']);
        foreach (self::FINANCE as $url) {
            $this->assertSame(403, $this->statusOf($url), "{$url} opened by the wallet permission");
        }
    }

    public function test_the_finance_permissions_and_the_platform_account_still_get_the_money_endpoints(): void
    {
        $this->staff(['browse-reports']);
        foreach (self::FINANCE as $url) {
            $this->assertSame(200, $this->statusOf($url), "{$url} refused a staff member holding browse-reports");
        }

        $this->staff(['browse-core-wallet-transactions']);
        $this->assertSame(200, $this->statusOf(self::WALLET), 'the wallet log refused a staff member holding browse-core-wallet-transactions');

        $this->staff(['*']);
        foreach (array_merge(self::FINANCE, [self::WALLET]) as $url) {
            $this->assertSame(200, $this->statusOf($url), "{$url} refused the platform account");
        }
    }

    public function test_the_bundle_cannot_be_used_to_reach_the_money_endpoints(): void
    {
        $this->staff(['browse-exchange']);

        foreach (array_merge(self::FINANCE, [self::WALLET]) as $url) {
            $response = $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
                ->get('/admin/statistics/bundle?u[]=' . urlencode($url));

            $this->assertStringNotContainsString('total_dollars', $response->getContent(), "{$url} leaked through the bundle");
            $this->assertStringNotContainsString('"operation"', $response->getContent(), "{$url} leaked through the bundle");
        }
    }

    public function test_staff_without_the_dashboard_permission_get_403_on_every_statistics_endpoint(): void
    {
        $this->staff(['browse-exchange']);
        foreach (self::STATISTICS as $url) {
            $this->assertSame(403, $this->statusOf($url), "{$url} answered a staff member with only browse-exchange");
        }

        // the money permissions do not open the dashboard's statistics either
        $this->staff(['browse-reports', 'browse-core-wallet-transactions']);
        foreach (self::STATISTICS as $url) {
            $this->assertSame(403, $this->statusOf($url), "{$url} opened by the finance permissions");
        }
    }

    public function test_the_dashboard_permission_opens_the_statistics_but_not_the_money(): void
    {
        $this->staff(['browse-dashboard']);

        foreach (self::STATISTICS as $url) {
            $this->assertSame(200, $this->statusOf($url), "{$url} refused a staff member holding browse-dashboard");
        }
        foreach (array_merge(self::FINANCE, [self::WALLET]) as $url) {
            $this->assertSame(403, $this->statusOf($url), "{$url} opened by browse-dashboard");
        }

        $this->staff(['*']);
        foreach (self::STATISTICS as $url) {
            $this->assertSame(200, $this->statusOf($url), "{$url} refused the platform account");
        }
    }

    public function test_the_statistics_are_not_reachable_through_the_bundle_without_the_permission(): void
    {
        $this->staff(['browse-exchange']);
        $query = implode('&', array_map(fn ($u) => 'u[]=' . urlencode($u), self::STATISTICS));
        $response = $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])->get('/admin/statistics/bundle?' . $query);

        // the bundle itself answers 200, one entry per part; a refused part carries no body (the trait reports an aborted part as status 500)
        $results = json_decode($response->getContent(), true)['results'] ?? null;
        $this->assertCount(count(self::STATISTICS), $results);
        foreach ($results as $i => $part) {
            $this->assertNotSame(200, $part['status'], self::STATISTICS[$i] . ' was served through the bundle');
            $this->assertNull($part['body'], self::STATISTICS[$i] . ' leaked a body through the bundle');
        }

        // control: the dashboard permission gets real parts through it
        $this->staff(['browse-dashboard']);
        $response = $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])->get('/admin/statistics/bundle?' . $query);
        foreach (json_decode($response->getContent(), true)['results'] as $i => $part) {
            $this->assertSame(200, $part['status'], self::STATISTICS[$i] . ' was refused through the bundle for browse-dashboard');
        }
    }

    public function test_the_game_endpoints_need_the_games_permission(): void
    {
        $games = ['game-summary', 'game-top-games', 'game-top-users'];

        foreach ([['browse-exchange'], ['browse-dashboard'], ['browse-reports', 'browse-core-wallet-transactions']] as $slugs) {
            $this->staff($slugs);
            foreach ($games as $endpoint) {
                $this->assertSame(403, $this->statusOf('/admin/statistics/' . $endpoint), "{$endpoint} answered " . implode(',', $slugs) . ' (it returns the platform profit)');
            }
        }

        $this->staff(['browse-games']);
        foreach ($games as $endpoint) {
            $this->assertSame(200, $this->statusOf('/admin/statistics/' . $endpoint), "{$endpoint} refused a staff member holding browse-games");
        }
        // the games permission is not the dashboard's
        foreach (self::STATISTICS as $url) {
            $this->assertSame(403, $this->statusOf($url), "{$url} opened by browse-games");
        }

        $this->staff(['*']);
        foreach ($games as $endpoint) {
            $this->assertSame(200, $this->statusOf('/admin/statistics/' . $endpoint), "{$endpoint} refused the platform account");
        }
    }
}
