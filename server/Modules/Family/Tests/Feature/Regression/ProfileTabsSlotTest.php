<?php

namespace Modules\Family\Tests\Feature\Regression;

use Modules\Family\Tests\Support\BaseFactoryColumns;
use Tests\Feature\Regression\RegressionTestCase;

use App\Admin\Support\ProfileTabs;
use App\Models\Admin;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * panel_profile_tabs: a feature adds a tab to the panel's user profile (admin/users/{id}) through ProfileTabs, and the
 * profile renders it without naming the feature.
 */
class ProfileTabsSlotTest extends RegressionTestCase
{
    use BaseFactoryColumns;
    protected function setUp(): void
    {
        parent::setUp();
        ProfileTabs::flush();
    }

    protected function tearDown(): void
    {
        ProfileTabs::flush();
        parent::tearDown();
    }

    private function adminWith(array $permissionSlugs): Admin
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'qa-pt-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA-PT',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('qa-pt-role-' . uniqid(), ['name' => 'QA PT Role']);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($permissionSlugs as $slug) {
            $permissionId = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?: DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'http_method' => '', 'http_path' => '', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
        }

        return Admin::find($adminId);
    }

    private function registerProbe(?string $permission = null): void
    {
        ProfileTabs::register('qa-probe', 'qa', 'qa probe tab', function (User $u, Request $r) {
            return '<p class="qa-probe-body">probe of ' . $u->id . ' page ' . e((string) $r->query('probe_page', '1')) . '</p>';
        }, $permission, 50);
    }

    public function test_a_registered_tab_shows_its_button_and_its_body_only_when_active(): void
    {
        $this->registerProbe();
        $this->actingAs($this->adminWith(['browse-users', 'show-users']), 'admin');
        $user = $this->makeUser();

        $html = $this->get('/admin/users/' . $user->id)->assertOk()->getContent();
        $this->assertStringContainsString('href="?tab=qa-probe"', $html);
        $this->assertStringNotContainsString('id="qa-probe-tab"', $html);
        $this->assertStringNotContainsString('qa-probe-body', $html, 'an inactive feature tab is not rendered');

        $html = $this->get('/admin/users/' . $user->id . '?tab=qa-probe&probe_page=3')->assertOk()->getContent();
        $this->assertStringContainsString('<p class="qa-probe-body">probe of ' . $user->id . ' page 3</p>', $html);
    }

    public function test_a_tab_with_a_permission_is_hidden_and_never_rendered_for_an_admin_without_it(): void
    {
        $this->registerProbe('browse-free-users');
        $user = $this->makeUser();

        $this->actingAs($this->adminWith(['browse-users', 'show-users']), 'admin');
        $html = $this->get('/admin/users/' . $user->id . '?tab=qa-probe')->assertOk()->getContent();
        $this->assertStringNotContainsString('href="?tab=qa-probe"', $html);
        $this->assertStringNotContainsString('qa-probe-body', $html);

        $this->actingAs($this->adminWith(['browse-users', 'show-users', 'browse-free-users']), 'admin');
        $html = $this->get('/admin/users/' . $user->id . '?tab=qa-probe')->assertOk()->getContent();
        $this->assertStringContainsString('qa-probe-body', $html);
    }

    public function test_a_base_tab_key_stays_the_base_tab(): void
    {
        ProfileTabs::register('bans', 'qa', 'qa bans', fn () => '<p class="qa-shadow">x</p>');
        $this->actingAs($this->adminWith(['browse-users', 'show-users', 'browse-bans']), 'admin');

        $html = $this->get('/admin/users/' . $this->makeUser()->id . '?tab=bans')->assertOk()->getContent();
        $this->assertStringNotContainsString('qa-shadow', $html);
        $this->assertSame(1, substr_count($html, 'href="?tab=bans"'));
        $this->assertSame([], ProfileTabs::visibleTo(null));
        $this->assertNull(ProfileTabs::render('bans', $this->makeUser(), Request::create('/'), null), 'the body of a base key is never the feature\'s');
    }

    /** surfaces: null = the user profile only (nothing changes for the tabs registered before surfaces existed); a list = those screens */
    public function test_a_tab_is_drawn_on_the_surfaces_it_names_and_the_render_learns_the_surface(): void
    {
        ProfileTabs::register('qa-default', 'qa', 'qa default', fn () => '<p class="qa-default-body">d</p>', null, 10);
        ProfileTabs::register('qa-all', 'qa', 'qa all', fn (User $u, Request $r, string $surface) => '<p class="qa-all-body">on ' . e($surface) . '</p>', null, 20, [ProfileTabs::SURFACE_PROFILE, 'free-users', 'users-family']);
        ProfileTabs::register('qa-widgets', 'qa', 'qa widgets', fn () => '<p class="qa-widgets-body">w</p>', null, 30, ['free-users', 'users-family']);

        $this->assertSame(['qa-default', 'qa-all'], array_column(ProfileTabs::forSurface(ProfileTabs::SURFACE_PROFILE, null), 'key'));
        $this->assertSame(['qa-all', 'qa-widgets'], array_column(ProfileTabs::forSurface('free-users', null), 'key'));
        $this->assertSame(['qa-all', 'qa-widgets'], array_column(ProfileTabs::forSurface('users-family', null), 'key'));
        $this->assertSame(['qa-default' => 'qa', 'qa-all' => 'qa'], ProfileTabs::registered());
        $this->assertSame(['qa-all' => 'qa', 'qa-widgets' => 'qa'], ProfileTabs::registered('free-users'));

        $free = ProfileTabs::forSurface('free-users', null)[0];
        $this->assertSame('<p class="qa-all-body">on free-users</p>', ($free['render'])($this->makeUser(), Request::create('/')), 'the render closure gets the surface it is drawn on');
        $this->assertSame('<p class="qa-all-body">on user_profile</p>', ProfileTabs::render('qa-all', $this->makeUser(), Request::create('/'), null));
    }


    public function test_surface_rules(): void
    {
        ProfileTabs::register('qa-x', 'qa', 'x', fn () => 'x', null, 100, ['free-users']);
        ProfileTabs::register('qa-x', 'other', 'x', fn () => 'x');   // the same key on ANOTHER surface is another owner's to take
        $this->assertSame(['qa-x' => 'qa'], ProfileTabs::registered('free-users'));
        $this->assertSame(['qa-x' => 'other'], ProfileTabs::registered());

        // the free-users screen draws no tab of its own, so a registration is shown; on the user profile the keys the
        // view draws itself are ignored
        $this->assertSame([], (ProfileTabs::BASE_KEYS_BY_SURFACE['free-users'] ?? []));
        ProfileTabs::register('reals', 'qa', 'shadow', fn () => '<p class="qa-shadow">s</p>', null, 100, ['free-users']);
        $this->assertCount(1, array_filter(ProfileTabs::forSurface('free-users', null), fn ($t) => $t['key'] === 'reals'), 'a feature tab on the free-users screen is drawn');
        ProfileTabs::register('bans', 'qa', 'shadow', fn () => '<p class="qa-shadow">s</p>');
        $this->assertSame([], array_filter(ProfileTabs::forSurface(ProfileTabs::SURFACE_PROFILE, null), fn ($t) => $t['key'] === 'bans'), 'a key the user profile still draws itself is ignored there');

        foreach ([
            fn () => ProfileTabs::register('qa-x', 'third', 'x', fn () => 'x', null, 100, ['free-users']),
            fn () => ProfileTabs::register('qa-y', 'qa', 'y', fn () => 'y', null, 100, []),
            fn () => ProfileTabs::register('qa-z', 'qa', 'z', fn () => 'z', null, 100, ['Not A Surface']),
        ] as $bad) {
            try {
                $bad();
                $this->fail('accepted a bad registration');
            } catch (\LogicException | \InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_registration_rules(): void
    {
        $this->registerProbe();
        $this->registerProbe();
        $this->assertSame(['qa-probe' => 'qa'], ProfileTabs::registered(), 'the same owner again replaces quietly');

        ProfileTabs::register('qa-a', 'qa', 'a', fn () => 'a', null, 90);
        ProfileTabs::register('qa-b', 'qa', 'b', fn () => 'b', null, 10);
        $this->assertSame(['qa-b', 'qa-probe', 'qa-a'], array_column(ProfileTabs::visibleTo(null), 'key'));

        try {
            ProfileTabs::register('qa-probe', 'other', 'x', fn () => 'x');
            $this->fail('another owner took a registered key');
        } catch (\LogicException) {
            $this->addToAssertionCount(1);
        }
        $this->expectException(\InvalidArgumentException::class);
        ProfileTabs::register('Bad Key"', 'qa', 'x', fn () => 'x');
    }

    public function test_after_is_ignored_on_the_widget_surfaces_and_for_an_unknown_anchor(): void
    {
        ProfileTabs::register('qa-w', 'qa', 'qa w', fn () => 'w', null, 10, ['free-users'], 'bans');
        ProfileTabs::register('qa-u', 'qa', 'qa u', fn () => 'u', null, 10, null, 'zzz');
        $this->assertArrayNotHasKey('after', ProfileTabs::forSurface('free-users', null)[0]);
        $this->assertSame([['key' => 'qa-u', 'label' => __('qa u')]], ProfileTabs::visibleTo(null));
    }
}
