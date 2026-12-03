<?php

namespace Tests\Feature\Admin;

use App\Admin\Support\DashboardSections;
use App\Admin\Support\PanelSlots;
use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The Overview of the dashboard is the statistics SECTIONS of everything installed; the base owns its users section and knows no
 * other by name (a feature adds one through the 'dashboard.section' slot); every administrator shows, hides and orders them for himself.
 */
class DashboardSectionsTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private const KEYS = ['qa_alpha', 'qa_beta'];

    protected function setUp(): void
    {
        parent::setUp();

        if (! Schema::hasTable('admin_dashboard_sections')) {
            $this->markTestSkipped('admin_dashboard_sections is missing: migrate the test database.');
        }
    }

    protected function tearDown(): void
    {
        foreach (self::KEYS as $key) {
            PanelSlots::forget('dashboard.section', $key);
        }
        parent::tearDown();
    }

    private function feature(string $key, int $order, ?\Closure $visible = null): void
    {
        PanelSlots::register('dashboard.section', $key, 'qa', array_filter([
            'view' => 'admin.partials.chartjs',
            'label' => 'QA ' . $key,
            'icon' => 'fa-flask',
            'order' => $order,
            'visible' => $visible,
        ]));
    }

    private function admin(bool $everything = true): Admin
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'qa-sec-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA-SEC', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId($everything ? 'administrator' : 'qa-sections-nobody-' . uniqid());
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        if ($everything) {
            $permissionId = DB::table('admin_permissions')->insertGetId([
                'name' => 'All permission ' . uniqid(), 'slug' => '*-' . uniqid(), 'http_method' => '', 'http_path' => '*',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
        }

        return Admin::find($adminId);
    }

    private function keys(?int $adminId): array
    {
        return array_column(DashboardSections::for($adminId), 'key');
    }

    public function test_the_base_has_its_users_section_and_a_feature_adds_its_own_in_order(): void
    {
        $this->feature('qa_alpha', 20);
        $this->feature('qa_beta', 5);

        $keys = $this->keys(null);
        $this->assertLessThan(array_search('users', $keys, true), array_search('qa_beta', $keys, true), 'order 5 comes before the users section (10)');
        $this->assertGreaterThan(array_search('users', $keys, true), array_search('qa_alpha', $keys, true), 'order 20 comes after it');
    }

    /** what the board sends at every change: hiding a card and moving one are both kept, the second save does not undo the first */
    public function test_the_board_saves_every_change_at_once_for_the_administrator_alone(): void
    {
        $admin = $this->admin();
        $other = $this->admin();
        \Encore\Admin\Facades\Admin::guard()->setUser($admin);

        $send = function (array $body): array {
            $request = \Illuminate\Http\Request::create('/admin/dashboard-sections', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], json_encode($body));
            $request->setJson(new \Symfony\Component\HttpFoundation\InputBag(json_decode(json_encode($body), true)));

            return app(\App\Admin\Controllers\AllStatisticController::class)->saveSections($request)->getData(true);
        };

        $this->assertTrue($send(['order' => [], 'hidden' => [], 'cards' => ['users/2' => ['users.total', 'users.new']], 'hidden_cards' => ['users.online']])['status']);
        $this->assertSame(['users.online'], DashboardSections::layout($admin->id)['hidden_cards']);

        $send(['order' => [], 'hidden' => [], 'cards' => ['users/2' => ['users.new', 'users.total']], 'hidden_cards' => ['users.online', 'users.total']]);
        $layout = DashboardSections::layout($admin->id);
        $this->assertSame(['users.new', 'users.total'], $layout['cards']->{'users/2'});
        $this->assertSame(['users.online', 'users.total'], $layout['hidden_cards']);
        $this->assertSame([], DashboardSections::layout($other->id)['hidden_cards'], 'an arrangement is never shared between two administrators');
    }

    /** a card is often a link: while the board is customized its tools must not follow it (the page used to leave before the save ran) */
    public function test_a_card_link_does_not_open_while_the_board_is_customized(): void
    {
        $js = (string) file_get_contents(base_path('public/js/panel-kit.js'));
        $this->assertMatchesRegularExpression("~closest\('\[data-board\]\.is-editing'\)\) \{ e\.preventDefault\(\); \}~", $js);
    }
}
