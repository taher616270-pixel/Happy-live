<?php

namespace Modules\Live\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;

/**
 * Modules\Live\Admin\Controllers\LiveStreamController::show() used to build and return
 * $content directly:
 *
 *     return $content->title(...)->description(...)->body(view(...));
 *
 * never calling parent::show($id, $content). MainController::show() is where
 * Permission::check('show-' . $this->permission_name) lives, so it never ran
 * for this screen - any authenticated admin_users row of type 'employee'
 * could open /admin/live-rooms/{id} regardless of its role's permissions.
 * RoomController's sibling show() already routed through parent::show() and
 * was never affected.
 *
 * Why this is a source check, not an HTTP request
 * ------------------------------------------------
 * /admin routes also carry Encore\Admin\Middleware\Permission, an OUTER gate
 * that checks the requesting user's admin_permissions.http_path against the
 * URL, independent of the controller's $permission_name. A test admin with
 * zero permission rows is denied by that outer gate regardless of whether
 * MainController::show()'s inner Permission::check() ever runs, so an
 * HTTP-level test cannot isolate this specific bug from that layer - it would
 * pass for the wrong reason on both the broken and the fixed controller. The
 * source is the only place the two are distinguishable.
 */
class LiveStreamAdminPermissionCheckTest extends RegressionTestCase
{
    /**
     * #456 step 4: the admin, region and country screens (live rooms and rooms) show a room
     * through ONE method, RoomProfileTrait::showRoomProfile(). It is the one that must call
     * parent::show(), or MainController::show()'s Permission::check() never runs.
     */
    public function test_the_one_room_profile_routes_through_main_controller_show_for_the_permission_check(): void
    {
        $this->assertShowCallsParentShow(
            'Modules/VoiceRooms/Admin/Controllers/Concerns/RoomProfileTrait.php',
            'function showRoomProfile($id, Content $content)',
            'RoomProfileTrait::showRoomProfile() builds $content and returns it directly again, '
            . 'without calling parent::show($id, $content) - MainController::show()\'s '
            . "Permission::check('show-' . \$this->permission_name) will not run, and any "
            . 'authenticated admin can open a room detail page regardless of their role.'
        );
    }

    /**
     * The profile of a stream is the feature's own page (a stream is not a room): the shared trait's show() checks the permission itself, and the
     * admin, region and country hosts declare no show() of their own, so there is no second copy that can skip the check.
     */
    public function test_every_live_room_screen_shows_a_stream_through_the_one_method_that_checks_the_permission(): void
    {
        $trait = str_replace("\r\n", "\n", (string) file_get_contents(base_path('Modules/Live/Admin/Controllers/Concerns/LiveStreamsPortalTrait.php')));
        $at = strpos($trait, 'function show($id, Content $content)');
        $this->assertNotFalse($at, 'LiveStreamsPortalTrait::show() not found.');
        $this->assertStringContainsString("Permission::check('show-' . \$this->permission_name)", substr($trait, $at, strpos($trait, "\n    }\n", $at) - $at), 'LiveStreamsPortalTrait::show() no longer checks the show permission: any authenticated admin could open a stream page.');

        foreach ([
            \Modules\Live\Admin\Controllers\LiveStreamController::class,
            \Modules\Live\Admin\Controllers\Portal\RegionLiveStreamController::class,
            \Modules\Live\Admin\Controllers\Portal\CountryLiveStreamController::class,
        ] as $class) {
            // a trait's method reports the using class as its declarer, so look at the file it is written in
            $file = str_replace('\\', '/', (new \ReflectionMethod($class, 'show'))->getFileName());
            $this->assertStringEndsWith('Concerns/LiveStreamsPortalTrait.php', $file, "{$class} has its own show(): a second copy of the profile page that can skip the permission check");
        }
    }

    private function assertShowCallsParentShow(string $relative, string $signature, string $message): void
    {
        $source = @file_get_contents(base_path($relative));
        $this->assertNotFalse($source, $relative . ' is unreadable.');

        $source = str_replace("\r\n", "\n", $source);

        $at = strpos($source, $signature);
        $this->assertNotFalse($at, $relative . ': ' . $signature . ' not found.');

        $closeAt = strpos($source, "\n    }\n", $at);
        $this->assertNotFalse($closeAt, $relative . ': could not find the end of the method.');

        $this->assertStringContainsString(
            'parent::show(',
            substr($source, $at, $closeAt - $at),
            $relative . ': ' . $message
        );
    }
}
