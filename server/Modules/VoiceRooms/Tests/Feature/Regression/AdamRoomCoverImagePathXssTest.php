<?php

namespace Modules\VoiceRooms\Tests\Feature\Regression;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\DetectsAdminExceptionPanel;
use Tests\Concerns\ProvisionsAdminRbac;

/**
 * Standing guard for two independent defects found while tracing
 * getImagePath() (app/helper/helpers.php):
 *
 * A. app/Admin/Controllers/TestController.php ("rooms-preview") extends the
 *    bare Encore Admin AdminController, not App Admin Controllers
 *    MainController, and never sets permission_name. That removes every
 *    write guard this panel normally has (MainController's own
 *    Permission::check on store/update/destroy, and
 *    EnforceResourcePermission, which only fires for MainController
 *    instances). The one gate left, the vendor Permission middleware, passes
 *    the instant ANY of the actor's permissions has an empty http_path -
 *    verified against meow_qa_a: 830 of 831 seeded admin_permissions rows do.
 *    Its form uses form->text('room_cover', ...) - a free-text field for a
 *    column that is everywhere else a server-generated, hash-named upload
 *    path - so any "employee" admin holding one everyday, rooms-unrelated
 *    permission can write an arbitrary string there.
 *
 * B. getImagePath($path) returns getDriverUrl() . '/' . $path with no
 *    escaping, and Modules/VoiceRooms/Admin/Controllers/RoomController.php interpolates
 *    that raw into an img src attribute inside a hand-built HTML string.
 *    A room_cover starting with a quote breaks out of that attribute.
 *
 * Each is tested in isolation so a partial fix still shows red where it
 * matters: (a) checks the write is rejected regardless of what
 * getImagePath()/RoomController do with the value; (b) checks the render is
 * safe regardless of how the value reached the column.
 */
class AdamRoomCoverImagePathXssTest extends \Tests\TestCase
{
    use \Modules\VoiceRooms\Tests\Support\RequiresFeatures;

    use DatabaseTransactions;
    use DetectsAdminExceptionPanel;
    use ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();

        // See RoomGridEscapesUserControlledFieldsTest: the admin exception
        // panel only renders with debug on, so a dead grid would otherwise
        // read as an empty (falsely passing) page.
        config(['app.debug' => true]);
    }

    private function requireTables(): void
    {
        foreach ([
            'rooms', 'admin_users', 'admin_roles', 'admin_role_users',
            'admin_permissions', 'admin_role_permissions',
        ] as $table) {
            if (! Schema::hasTable($table)) {
                $this->markTestSkipped("required table {$table} missing in the test DB.");
            }
        }
    }

    /**
     * Fix A guard, general form. TestController ("rooms-preview") was deleted
     * outright rather than gated - it was unreferenced anywhere in the tree,
     * had no admin_menu row, and existed only to let any admin free-text a
     * column every legitimate writer treats as a server-generated upload
     * path. Two independent checks, so either kind of regression goes red:
     *
     *  1. The dead route must not come back silently (404, not 403/200).
     *  2. No OTHER admin controller, anywhere in the tree, may bind a plain
     *     text/textarea form field to a column name that getImagePath()
     *     callers treat as an image path. This is the same static check that
     *     found the single instance in the first place (TestController was
     *     the ONLY hit across the whole app/ and Modules/ tree) - encoded so
     *     a future scaffold making the same mistake fails here instead of
     *     shipping.
     */
    public function test_no_admin_route_lets_an_employee_write_free_text_into_an_image_path_column(): void
    {
        $this->requireTables();

        $lowPrivId = $this->makeEmployee('adam-lowpriv-write', ['edit-users']);

        // The collection URL (no {id}) on purpose: an id-scoped URL
        // (rooms-preview/1) would 404 on a nonexistent room row even while
        // the resource route still exists (findOrFail in the vendor
        // show()/update() default), which would mask the route coming back.
        // The base URL 404s if and only if Laravel's router has never heard
        // of "rooms-preview" at all - true 404 vs "record missing" 404 stay
        // distinguishable this way.
        foreach (['get', 'post'] as $verb) {
            $response = $this->actingAs(Admin::find($lowPrivId), 'admin')
                ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
                ->{$verb}('/admin/rooms-preview', ['room_cover' => "' onerror='alert(1)"]);

            $this->assertSame(
                404,
                $response->getStatusCode(),
                "admin/rooms-preview must be gone (404) on {$verb}, got {$response->getStatusCode()}. "
                . 'TestController.php was deleted as dead scaffolding - if this is back, it must ship '
                . 'gated (MainController + permission_name) at minimum, not reintroduced bare.'
            );
        }

        $hits = $this->findFreeTextImagePathFormFields();

        $this->assertSame(
            [],
            $hits,
            "A non-upload text/textarea form field is bound to an image-path column: "
            . implode('; ', $hits) . '. Every other writer of these columns is a hash-named, '
            . 'server-generated upload path (Common::upload/uploadOptimized) - a free-text field '
            . 'on the same column lets any admin holding it plant HTML/script that getImagePath() '
            . 'renderers interpolate unescaped.'
        );
    }

    /**
     * Scans every admin/portal controller source file for
     * $form->text(...)/$form->textarea(...) bound to a column name this
     * codebase uses as an image path (the getImagePath() callers audited for
     * this finding: avatar, room_cover, img/image, icon, flag, logo,
     * background, photo/picture). Scoped to room_cover for this guard - the
     * broader sweep (avatar/img/icon/flag/logo/background/photo) surfaced two
     * more, narrower-scope hits (users.img_1 via ReportUserController and
     * the removed users-settings screen, both gated behind a real, specific edit-
     * permission unlike rooms-preview) reported separately rather than fixed
     * here, to keep this guard matched to the exact defect it was written
     * for. Source scan, not a route sweep, because a future instance would
     * not be reachable at any URL this test could enumerate in advance.
     *
     * @return list<string> "relative/path.php:field_name"
     */
    private function findFreeTextImagePathFormFields(): array
    {
        $columnPattern = '(room_cover)';
        $pattern = '/\$form->(?:text|textarea)\(\s*[\'"]([a-zA-Z0-9_]*' . $columnPattern . '[a-zA-Z0-9_]*)[\'"]/i';

        $roots = [
            base_path('app/Admin/Controllers'),
            base_path('Modules'),
        ];

        $hits = [];

        foreach ($roots as $root) {
            if (! is_dir($root)) {
                continue;
            }

            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)
            );

            foreach ($iterator as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }

                $contents = file_get_contents($file->getPathname());

                if (! str_contains($contents, '$form->text')) {
                    continue;
                }

                if (! preg_match_all($pattern, $contents, $matches, PREG_SET_ORDER)) {
                    continue;
                }

                foreach ($matches as $match) {
                    $relative = str_replace(base_path() . DIRECTORY_SEPARATOR, '', $file->getPathname());
                    $hits[] = $relative . ':' . $match[1];
                }
            }
        }

        sort($hits);

        return $hits;
    }

    /**
     * Fix B guard. Seeds rooms.room_cover directly - bypassing rooms-preview
     * entirely - so this measures only the render side: whatever reached the
     * column, RoomController's grid must not turn it into a live element.
     */
    public function test_room_cover_containing_html_metacharacters_cannot_break_out_of_the_admin_rooms_grid_markup(): void
    {
        $this->requireTables();

        $marker = 'ADAMESC' . strtoupper(substr(md5(uniqid('', true)), 0, 10));

        $owner = User::factory()->create();
        DB::table('users')->where('id', $owner->id)->update([
            'uid'       => 973000000 + $owner->id,
        ]);

        $payload = "APOS onerror=APOSalert(1)APOS data-adam=APOS{$marker}";
        $payload = str_replace('APOS', "'", $payload);

        $roomId = DB::table('rooms')->insertGetId([
            'numid'       => (string) random_int(100000000, 999999999),
            'uid'         => $owner->id,
            'room_status' => '1',
            'room_name'   => 'ADAM-ESCAPE-ROOM-' . $marker,
            'room_cover'  => $payload,
            'type'        => 'audio',
            'microphone'  => (string) $owner->id,
            'max_admin'   => 5,
            'session'     => 0,
            'hour_hot'    => 0,
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);

        $platformAdminId = $this->makePlatformAdmin('adam-super-escape');

        $view = $this->actingAs(Admin::find($platformAdminId), 'admin')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->get('/admin/rooms');

        $this->assertSame(200, $view->getStatusCode(), '/admin/rooms did not answer 200.');
        $this->assertNoAdminExceptionPanel($view, '/admin/rooms');

        $body = (string) $view->getContent();

        $this->assertStringContainsString(
            'ADAM-ESCAPE-ROOM-' . $marker,
            $body,
            'The seeded room never reached the page, so the room_cover column callback never ran.'
        );

        $hits = $this->onErrorAttributesCarrying($body, $marker);

        $this->assertSame(
            [],
            $hits,
            "/admin/rooms built a live onerror-carrying element out of rooms.room_cover for marker "
            . "{$marker}: " . implode(', ', $hits) . '. getImagePath() output must be escaped at the '
            . 'point it is interpolated into this raw HTML string.'
        );
    }

    /**
     * Fourth path for the room_name XSS the other agent closed in all three
     * RoomController grid copies (see bda2aad): GiftLogSummaryController::
     * entityDisplay() renders room_name (and agency/user name, on the other
     * filter tabs) into the same kind of hand-built HTML string, unescaped,
     * completely independently of those three copies - so that fix did not
     * reach this screen. Fixed at the single shared entityDisplay() function
     * rather than duplicated per filter branch.
     */
    public function test_gift_summary_rooms_tab_escapes_room_name_and_does_not_double_escape_the_cover_image(): void
    {
        $this->requireFeatures('Gifts');
        $this->requireTables();
        foreach (['gift_logs', 'rooms'] as $table) {
            if (! Schema::hasTable($table)) {
                $this->markTestSkipped("required table {$table} missing in the test DB.");
            }
        }

        $marker = 'ADAMGLS' . strtoupper(substr(md5(uniqid('', true)), 0, 10));

        $owner = User::factory()->create();
        DB::table('users')->where('id', $owner->id)->update([
            'uid'       => 974000000 + $owner->id,
        ]);

        $roomId = DB::table('rooms')->insertGetId([
            'numid'       => (string) random_int(100000000, 999999999),
            'uid'         => $owner->id,
            'room_status' => '1',
            'room_name'   => "<img src=x data-adam='{$marker}' onerror=alert(1)>",
            'type'        => 'audio',
            'microphone'  => (string) $owner->id,
            'max_admin'   => 5,
            'session'     => 0,
            'hour_hot'    => 0,
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);

        DB::table('gift_logs')->insert([
            'room_id'      => $roomId,
            'roomowner_id' => $owner->id,
            'giftId'       => 1,
            'giftName'     => 'adam-guard-gift',
            'giftNum'      => 1,
            'giftPrice'    => 10,
            'receiver_obtain' => 0,
            'sender_id'    => $owner->id,
            'receiver_id'  => $owner->id,
            'type'         => 1,
            'created_at'   => now(),
            'updated_at'   => now(),
        ]);

        // Filtered to this room: the unfiltered rooms tab is a paginated list over EVERY room with gift logs, so on a database that
        // holds leftovers the new (highest id) room is on a later page and the test would fail for a reason that has nothing to do with escaping.
        $platformAdminId = $this->makePlatformAdmin('adam-super-gls');
        // a fresh install ships the gifts switch closed (FeatureScreenGuard answers 403 on /admin/gift-summary); the rows roll back, the cached answer does not
        DB::table('app_features')->updateOrInsert(['slug' => 'gifts'], ['name' => 'Gifts Feature', 'status' => 1]);
        \Illuminate\Support\Facades\Cache::forget('app_feature_status_gifts');
        $this->beforeApplicationDestroyed(static fn () => \Illuminate\Support\Facades\Cache::forget('app_feature_status_gifts'));

        $view = $this->actingAs(Admin::find($platformAdminId), 'admin')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->get('/admin/gift-summary?filter=rooms&room_id=' . $roomId);

        $this->assertSame(200, $view->getStatusCode(), '/admin/gift-summary did not answer 200.');
        $this->assertNoAdminExceptionPanel($view, '/admin/gift-summary');

        $body = (string) $view->getContent();

        $this->assertStringContainsString(
            'admin/rooms/' . $roomId,
            $body,
            'The seeded room never reached the page, so entityDisplay() never ran for it.'
        );

        $hits = $this->onErrorAttributesCarrying($body, $marker);

        $this->assertSame(
            [],
            $hits,
            "/admin/gift-summary built a live onerror-carrying element out of rooms.room_name for "
            . "marker {$marker}: " . implode(', ', $hits) . '. entityDisplay() must escape $name the '
            . 'same way the RoomController grid copies do.'
        );

        $this->assertStringContainsString(
            '&lt;img src=x',
            $body,
            '/admin/gift-summary does not show the room name escaped - it was dropped or mangled '
            . 'instead of escaped.'
        );

        $this->assertStringNotContainsString(
            '&amp;lt;img',
            $body,
            '/admin/gift-summary escaped the room name twice.'
        );
    }

    /**
     * Sanity control for the harness itself: a screen this app DOES gate
     * correctly (MainController-derived, permission_name = 'rooms') must 403
     * the same actor on the same unrelated permission. If this ever goes
     * green->red on its own, the harness broke, not the finding.
     */
    public function test_control_a_properly_gated_screen_still_rejects_the_same_actor(): void
    {
        $this->requireTables();

        $lowPrivId = $this->makeEmployee('adam-lowpriv-control', ['edit-users']);

        $response = $this->actingAs(Admin::find($lowPrivId), 'admin')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->get('/admin/rooms/create');

        $this->assertSame(
            403,
            $response->getStatusCode(),
            'Control check failed: a properly gated screen let a junior employee through too.'
        );
    }

    private function makeEmployee(string $tag, array $permissionSlugs): int
    {
        $suffix = uniqid();

        $adminId = DB::table('admin_users')->insertGetId([
            'email'   => $tag . '-' . $suffix,
            'password'   => bcrypt('x'),
            'name'       => 'Adam-' . $tag,
            'type'       => 'employee',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $roleId = $this->adminRoleId($tag . '-' . $suffix, ['name' => 'Adam ' . $tag]);

        DB::table('admin_role_users')->insert([
            'role_id'    => $roleId,
            'user_id'    => $adminId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ($permissionSlugs as $slug) {
            DB::table('admin_role_permissions')->insert([
                'role_id'       => $roleId,
                'permission_id' => $this->reusePermissionId($slug),
                'created_at'    => now(),
                'updated_at'    => now(),
            ]);
        }

        return (int) $adminId;
    }

    private function makePlatformAdmin(string $tag): int
    {
        $suffix = uniqid();

        $adminId = DB::table('admin_users')->insertGetId([
            'email'   => $tag . '-' . $suffix,
            'password'   => bcrypt('x'),
            'name'       => 'Adam-' . $tag,
            'type'       => 'employee',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $roleId = $this->adminRoleId('administrator');

        DB::table('admin_role_users')->insert([
            'role_id'    => $roleId,
            'user_id'    => $adminId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $permissionId = DB::table('admin_permissions')->insertGetId([
            'name'        => 'All permission ' . $suffix,
            'slug'        => 'wildcard-' . $suffix,
            'http_method' => '',
            'http_path'   => 'placeholder',
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);

        DB::table('admin_permissions')->where('id', $permissionId)->update([
            'slug'      => '*-' . $suffix,
            'http_path' => '*',
        ]);

        DB::table('admin_role_permissions')->insert([
            'role_id'       => $roleId,
            'permission_id' => $permissionId,
            'created_at'    => now(),
            'updated_at'    => now(),
        ]);

        return (int) $adminId;
    }

    private function reusePermissionId(string $slug): int
    {
        $existing = DB::table('admin_permissions')->where('slug', $slug)->value('id');

        if ($existing) {
            return (int) $existing;
        }

        return (int) DB::table('admin_permissions')->insertGetId([
            'name'        => $slug,
            'slug'        => $slug,
            'http_method' => '',
            'http_path'   => '',
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);
    }

    private function onErrorAttributesCarrying(string $body, string $marker): array
    {
        $document = new \DOMDocument();

        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8">' . $body, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $found = [];

        foreach ((new \DOMXPath($document))->query('//img[@onerror]') as $img) {
            if (! str_contains($img->getAttribute('onerror'), 'alert(1)')) {
                continue;
            }

            if ($img->getAttribute('data-adam') !== $marker) {
                continue;
            }

            $found[] = 'img@onerror=' . $img->getAttribute('onerror');
        }

        return $found;
    }
}
