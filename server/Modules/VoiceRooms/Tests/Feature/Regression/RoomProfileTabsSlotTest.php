<?php

namespace Modules\VoiceRooms\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;
use Modules\VoiceRooms\Admin\RoomProfileTabs;
use App\Models\Admin;
use Modules\VoiceRooms\Entities\Room;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * panel_room_profile_tabs: a feature adds a tab to the panel's room profile (admin/rooms/{id}) through RoomProfileTabs, and the
 * profile renders it without naming the feature. With nothing registered the screen is the base's alone.
 */
class RoomProfileTabsSlotTest extends RegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        RoomProfileTabs::flush();
    }

    protected function tearDown(): void
    {
        RoomProfileTabs::flush();
        parent::tearDown();
    }

    private function adminWith(array $permissionSlugs): Admin
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'qa-rpt-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA-RPT',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('qa-rpt-role-' . uniqid(), ['name' => 'QA RPT Role']);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($permissionSlugs as $slug) {
            $permissionId = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?: DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'http_method' => '', 'http_path' => '', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
        }

        return Admin::find($adminId);
    }

    private function makeRoom(): int
    {
        $owner = $this->makeUser();

        return (int) DB::table('rooms')->insertGetId([
            'numid' => (string) random_int(100000, 999999) . random_int(10, 99), 'uid' => $owner->id, 'room_name' => 'RPT',
            'type' => 'audio', 'target_lifetime_diamonds' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function registerProbe(?string $permission = null): void
    {
        RoomProfileTabs::register('qa-probe', 'qa', 'qa probe tab', function (Room $room, Request $r) {
            return '<p class="qa-probe-body">probe of ' . $room->id . ' page ' . e((string) $r->query('probe_page', '1')) . '</p>';
        }, $permission, 50);
    }

    public function test_a_registered_tab_shows_its_button_and_its_body_only_when_active(): void
    {
        $this->registerProbe();
        $this->actingAs($this->adminWith(['browse-rooms', 'show-rooms']), 'admin');
        $room = $this->makeRoom();

        $html = $this->get('/admin/rooms/' . $room . '?tab=admins')->assertOk()->getContent();
        $this->assertStringContainsString('href="?tab=qa-probe"', $html);
        $this->assertStringContainsString('id="qa-probe-tab"', $html);
        $this->assertStringNotContainsString('qa-probe-body', $html, 'an inactive feature tab is not rendered');

        $html = $this->get('/admin/rooms/' . $room . '?tab=qa-probe&probe_page=3')->assertOk()->getContent();
        $this->assertStringContainsString('<p class="qa-probe-body">probe of ' . $room . ' page 3</p>', $html);
    }

    public function test_with_nothing_registered_the_screen_has_no_feature_tab(): void
    {
        $this->actingAs($this->adminWith(['browse-rooms', 'show-rooms']), 'admin');
        $html = $this->get('/admin/rooms/' . $this->makeRoom() . '?tab=admins')->assertOk()->getContent();

        $this->assertStringNotContainsString('qa-probe', $html);
        $this->assertSame([], RoomProfileTabs::visibleTo(null));
        $this->assertStringContainsString('href="?tab=admins"', $html, 'the base tabs are untouched');
    }

    public function test_a_tab_with_a_permission_is_hidden_and_never_rendered_for_an_admin_without_it(): void
    {
        $this->registerProbe('browse-room-probe');
        $room = $this->makeRoom();

        $this->actingAs($this->adminWith(['browse-rooms', 'show-rooms']), 'admin');
        $html = $this->get('/admin/rooms/' . $room . '?tab=qa-probe')->assertOk()->getContent();
        $this->assertStringNotContainsString('href="?tab=qa-probe"', $html);
        $this->assertStringNotContainsString('qa-probe-body', $html);

        $this->actingAs($this->adminWith(['browse-rooms', 'show-rooms', 'browse-room-probe']), 'admin');
        $html = $this->get('/admin/rooms/' . $room . '?tab=qa-probe')->assertOk()->getContent();
        $this->assertStringContainsString('qa-probe-body', $html);
    }

    public function test_a_key_the_base_renders_itself_is_ignored_and_a_second_owner_is_refused(): void
    {
        RoomProfileTabs::register('admins', 'some_feature', 'admins', fn () => 'FEATURE-ADMINS');
        $this->assertSame([], RoomProfileTabs::visibleTo(null), 'the base still draws "admins" until it deletes its own tab and the key');

        RoomProfileTabs::register('qa-one', 'owner-a', 'one', fn () => 'a');
        RoomProfileTabs::register('qa-one', 'owner-a', 'one again', fn () => 'a2');   // the same owner booting twice: replaced quietly
        $this->expectException(\LogicException::class);
        RoomProfileTabs::register('qa-one', 'owner-b', 'one', fn () => 'b');
    }

    public function test_tabs_come_in_order_and_a_bad_key_is_refused(): void
    {
        RoomProfileTabs::register('qa-late', 'qa', 'late', fn () => '', null, 90);
        RoomProfileTabs::register('qa-early', 'qa', 'early', fn () => '', null, 10);
        $this->assertSame(['qa-early', 'qa-late'], array_column(RoomProfileTabs::visibleTo(null), 'key'));
        $this->assertNull(RoomProfileTabs::render('nope', new Room(), new Request(), null));

        $this->expectException(\InvalidArgumentException::class);
        RoomProfileTabs::register('Bad Key', 'qa', 'x', fn () => '');
    }
}
