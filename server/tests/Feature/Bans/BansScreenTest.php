<?php

namespace Tests\Feature\Bans;

use App\Admin\Controllers\BanController;
use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\AppliesPanelBans;
use Tests\Concerns\FakesNotifier;
use Tests\TestCase;

/**
 * The bans screen of the panel: the list, the user search behind its "New ban" drawer and the lift button. Those are its three actions
 * and the only three. The screen was rebuilt as a list plus a drawer; the resource actions it had before (show, edit, create) called
 * detail() and form(), which this controller never had, and no URL reached them: dead, and broken the moment anything did.
 */
class BansScreenTest extends TestCase
{
    use AppliesPanelBans;
    use DatabaseTransactions;
    use FakesNotifier;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Queue::fake();
        $this->fakeNotifier();
        app()->setLocale('en');
    }

    /** a panel employee holding exactly these permissions (the rows come from the seeder the suite database is prepared with) @param list<string> $slugs */
    private function employee(array $slugs): Admin
    {
        $tag = 'bans-screen-' . bin2hex(random_bytes(4));
        $adminId = (int) DB::table('admin_users')->insertGetId(['email' => $tag, 'password' => bcrypt('x'), 'name' => $tag, 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        $roleId = $this->adminRoleId($tag, ['name' => $tag]);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($slugs as $slug) {
            $permissionId = DB::table('admin_permissions')->where('slug', $slug)->value('id');
            $this->assertNotNull($permissionId, "the permission seeder has no row for [{$slug}]");
            DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
        }
        Admin::flushAllCachedPermissions();

        return Admin::findOrFail($adminId);
    }

    /** an account banned through the panel's own action, as the list will show it */
    private function bannedUser(): \App\Models\User
    {
        $user = $this->appUser(['name' => 'Qa Ban Target']);
        $this->applyPanelBan($user, ['duration' => 'permanent', 'type' => ['normal']]);

        return $user;
    }

    public function test_the_operator_opens_the_list_and_sees_the_ban_its_status_and_the_buttons(): void
    {
        $user = $this->bannedUser();

        $html = $this->actingAs($this->banOperator(), 'admin')->get('/admin/bans')->assertOk()->assertSee('Qa Ban Target')->getContent();

        $this->assertStringContainsString('>Active</span>', $html, 'the ban reads Active');
        $this->assertMatchesRegularExpression('/data-ban-lift="1"[^>]*data-user-id="' . $user->id . '"/', $html, 'the lift button of this ban');
        $this->assertStringContainsString('id="bnd-root"', $html, 'the "New ban" drawer');
    }

    public function test_an_employee_who_may_only_browse_sees_the_list_without_the_lift_button_or_the_drawer(): void
    {
        $user = $this->bannedUser();

        $html = $this->actingAs($this->employee(['browse-bans']), 'admin')->get('/admin/bans')->assertOk()->assertSee('Qa Ban Target')->getContent();

        $this->assertStringNotContainsString('data-user-id="' . $user->id . '"', $html, 'no lift button without delete-bans');
        $this->assertStringNotContainsString('id="bnd-root"', $html, 'no "New ban" drawer without create-bans');
    }

    public function test_an_employee_without_browse_bans_is_refused(): void
    {
        $this->bannedUser();

        // a refused panel page ends the process in Pjax unless the call is an Ajax one: with the header it is a real 403
        $this->actingAs($this->employee(['browse-users']), 'admin')->get('/admin/bans', ['X-Requested-With' => 'XMLHttpRequest'])->assertForbidden();
    }

    public function test_the_drawer_finds_the_user_and_counts_the_bans_that_are_on(): void
    {
        $user = $this->bannedUser();

        $found = collect($this->actingAs($this->banOperator(), 'admin')->getJson('/admin/bans/lookup?q=' . urlencode('Qa Ban'))->assertOk()->json('data'))->firstWhere('id', $user->id);

        $this->assertNotNull($found, 'the search finds the user by name');
        $this->assertSame(1, $found['active_bans']);
    }

    public function test_the_lift_button_lifts_the_ban_and_keeps_the_row(): void
    {
        $user = $this->bannedUser();
        $operator = $this->banOperator();

        $this->actingAs($operator, 'admin')->postJson('/admin/custom-delete-ban', ['user_id' => $user->id, 'type' => 'normal'])->assertOk()->assertExactJson(['status' => true, 'lifted' => 1]);

        $row = DB::table('bans')->where('user_id', $user->id)->first();
        $this->assertNotNull($row->lifted_at, 'lifted, not deleted');
        $this->assertSame($operator->id, (int) $row->lifted_by);
    }

    public function test_the_urls_of_the_removed_resource_actions_are_not_there(): void
    {
        $this->actingAs($this->banOperator(), 'admin');

        foreach (['/admin/bans/create', '/admin/bans/1', '/admin/bans/1/edit'] as $url) {
            $this->get($url)->assertNotFound();
        }
    }

    public function test_the_controller_declares_the_actions_the_routes_serve_and_no_other(): void
    {
        $declared = collect((new \ReflectionClass(BanController::class))->getMethods(\ReflectionMethod::IS_PUBLIC))
            ->filter(fn (\ReflectionMethod $method) => $method->class === BanController::class && ! $method->isStatic())
            ->map(fn (\ReflectionMethod $method) => $method->name)->sort()->values()->all();

        $routed = collect(app('router')->getRoutes()->getRoutes())->map(fn ($route) => $route->getActionName())
            ->filter(fn (string $action) => str_starts_with($action, BanController::class . '@'))
            ->map(fn (string $action) => substr($action, strlen(BanController::class) + 1))->unique()->sort()->values()->all();

        $this->assertSame($routed, $declared, 'an action of BanController no route serves is dead (show, edit and create called detail() and form(), which it never had); a route with no action is a 500');
    }
}
