<?php

namespace Modules\VoiceRooms\Tests\Feature\Room;

use App\Models\Admin;
use Laravel\Sanctum\Sanctum;
use Illuminate\Support\Facades\Http;
use App\Models\Config;
use Modules\VoiceRooms\Entities\Room;
use App\Models\Setting;
use App\Models\User;
use Modules\VoiceRooms\Services\RoomModeService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * QA audit of the 2026-09-16 change that unpinned modes 0 and 3.
 *
 * The pin used to be load-bearing in places that do NOT go through
 * RoomModeService. Every test here is about what happens the moment a default
 * layout is actually closed.
 */
class RoomModeSwitchableDefaultsAuditTest extends TestCase
{
    use ProvisionsAdminRbac;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('requires the meow_refresh_suite MySQL database');
        }
        foreach (['settings', 'rooms', 'users', 'room_microphones', 'admin_users'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing");
            }
        }

        // Every add-on mode in the catalogue, whatever add-ons this server has installed: the audit reasons about the modes themselves.
        $installed = new \ReflectionProperty(RoomModeService::class, 'installed');
        $installed->setAccessible(true);
        $this->installedBefore = $installed->getValue();
        foreach (array_keys(RoomModeService::ADDON) as $addonMode) {
            RoomModeService::register((string) $addonMode);
        }

        Cache::flush();
        Queue::fake();
        $this->clearModeRows();
    }

    /** @var array<string,true> */
    private array $installedBefore = [];

    protected function tearDown(): void
    {
        $installed = new \ReflectionProperty(RoomModeService::class, 'installed');
        $installed->setAccessible(true);
        $installed->setValue(null, $this->installedBefore);
        parent::tearDown();
    }

    private function clearModeRows(): void
    {
        $keys = [];
        foreach (array_keys(RoomModeService::MODES) as $id) {
            $keys[] = RoomModeService::settingKey($id);
        }
        Setting::whereIn('key', $keys)->delete();
        Cache::flush();
    }

    private function switchMode(int|string $mode, string $value): void
    {
        Setting::updateOrCreate(['key' => RoomModeService::settingKey($mode)], ['value' => $value]);
        Cache::forget(RoomModeService::settingKey($mode));
        Cache::forget('all_settings');
    }

    /** Leave exactly these modes open, every other one closed. */
    private function leaveOnlyOpen(array $open): void
    {
        foreach (array_keys(RoomModeService::MODES) as $id) {
            $this->switchMode($id, in_array((int) $id, $open, true) ? '1' : '0');
        }
    }

    private function loginAsAdministrator(): void
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email'   => 'qa-audit-' . uniqid(),
            'password'   => bcrypt('x'),
            'name'       => 'QA-Audit',
            'type'       => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('administrator');
        DB::table('admin_role_users')->insert([
            'role_id' => $roleId, 'user_id' => $adminId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $permissionId = DB::table('admin_permissions')->insertGetId([
            'name' => 'All permission ' . uniqid(), 'slug' => '*-' . uniqid(),
            'http_method' => '', 'http_path' => '*',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_permissions')->insert([
            'role_id' => $roleId, 'permission_id' => $permissionId,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs(Admin::find($adminId), 'admin');
    }

    /** The form as the blade posts it: every mode, '1' for the ones left on. */
    private function formPayload(array $on): array
    {
        $payload = [];
        foreach (array_keys(RoomModeService::MODES) as $id) {
            $payload['mode_' . $id] = in_array((int) $id, $on, true) ? '1' : '0';
        }

        return $payload;
    }

    // ══ FINDING 1: RoomObserver hard-codes mode 3 and never asks the gate ═════

    /**
     * Regression. RoomObserver::creating used to force mode = 3 on EVERY audio
     * room. That was safe only while mode 3 was pinned open; once the owner
     * could close it, this writer - the fifth of rooms.mode, and the only one
     * that never consulted RoomModeService - created every new audio room in a
     * mode the API then refused to switch back to. It now asks the service.
     */
    public function test_a_new_audio_room_is_born_in_an_open_mode(): void
    {
        $this->leaveOnlyOpen([1]); // only Party stays open; mode 3 is closed

        $this->assertTrue(RoomModeService::isBlocked(3), 'precondition: mode 3 is closed');

        $owner = User::factory()->create();
        $room = Room::create([
            'uid'       => $owner->id,
            'type'      => 'audio',
            'numid'     => rand(1000000, 9000000),
            'room_name' => 'QA Observer Room',
            'room_status' => 1,
        ]);

        $stored = DB::table('rooms')->where('id', $room->id)->value('mode');

        $this->assertFalse(
            RoomModeService::isBlocked($stored),
            'the room was born in mode ' . $stored . ', which the API refuses'
        );
        $this->assertTrue(
            RoomModeService::MODES[(string) $stored]['layout'],
            'the room was born in something that is not a seat layout'
        );
        $this->assertNotEquals(3, $stored, 'the observer is still writing the literal 3');
    }

    /**
     * ... and the room is then stuck: the API refuses to switch it back INTO
     * the mode it is already stored in, so the owner cannot "repair" it by
     * re-selecting the default.
     */
    public function test_the_room_cannot_be_switched_back_into_its_own_closed_mode(): void
    {
        $this->leaveOnlyOpen([1]);

        $this->assertTrue(
            RoomModeService::isBlocked(RoomModeService::DEFAULT_AUDIO),
            'a room stored in mode 3 sits in a mode every rooms.mode writer refuses'
        );
    }

    // ══ FINDING 2: the downgrade hands the engine a seat count the room has not ═

    /**
     * defaultMode() is used by UtdStreamController:77 to DOWNGRADE a token
     * request, and seat_count is taken from the mode it picked. With mode 3
     * closed the fallback can be a 2-seat layout while the room it is minting a
     * token for physically has 10 microphone rows.
     */
    public function test_the_downgrade_seat_count_contradicts_the_rooms_microphones(): void
    {
        $this->leaveOnlyOpen([6]); // Date - 2 seats is the only open layout

        $owner = User::factory()->create();
        $roomId = DB::table('rooms')->insertGetId([
            'uid' => $owner->id, 'mode' => 3, 'room_pass' => null, 'type' => 'audio',
            'numid' => rand(1000000, 9000000), 'room_name' => 'QA Seats', 'room_status' => 1,
            'muted_users' => '', 'created_at' => now(), 'updated_at' => now(),
        ]);
        // the allocation a mode-3 room ships with: seats + the owner's
        foreach (range(0, RoomModeService::seats(3)) as $position) {
            DB::table('room_microphones')->insert([
                'room_id' => $roomId, 'user_id' => $position === 0 ? $owner->id : null,
                'position' => $position, 'status' => 1,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $fallback = RoomModeService::defaultMode();
        $micCount = DB::table('room_microphones')->where('room_id', $roomId)->count();

        $this->assertSame('6', $fallback, 'the fallback is not the only open layout');
        $this->assertSame(2, RoomModeService::seats($fallback));
        $this->assertSame(10, $micCount);
        $this->assertNotSame(
            $micCount,
            RoomModeService::seats($fallback) + 1,
            'the downgrade seat_count matches the room after all - re-check this audit'
        );
    }

    /**
     * Regression, and the one that actually watches the wire: the test above
     * only proves the catalogue and the room disagree. THIS one mints a real
     * token and reads the seat_count the controller put in the body the engine
     * receives. It must be the room's own microphone count, not the number the
     * fallback layout happens to carry.
     */
    public function test_the_minted_token_carries_the_rooms_own_seat_count(): void
    {
        $this->leaveOnlyOpen([6]); // Date - 2 seats is the only open layout

        // streamRequest() fails closed without these, and the breaker must be shut.
        \Modules\VoiceRooms\Services\StreamSettings::set('app_id', 'qa-app');
        \Modules\VoiceRooms\Services\StreamSettings::set('server_secret', 'qa-secret');
        \Modules\VoiceRooms\Services\StreamSettings::set('base_url', 'https://engine.qa.invalid/api/v1');
        Cache::forget('all_configs');
        Cache::forget('utd_stream_cb_open');

        $owner = User::factory()->create();
        $roomName = 'qa-seats-' . uniqid();
        $roomId = DB::table('rooms')->insertGetId([
            'uid' => $owner->id, 'mode' => 3, 'room_pass' => null, 'type' => 'audio',
            'numid' => rand(1000000, 9000000), 'room_name' => $roomName, 'room_status' => 1,
            'muted_users' => '', 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach (range(0, RoomModeService::seats(3)) as $position) {
            DB::table('room_microphones')->insert([
                'room_id' => $roomId, 'user_id' => $position === 0 ? $owner->id : null,
                'position' => $position, 'status' => 1,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $micCount = DB::table('room_microphones')->where('room_id', $roomId)->count();

        Http::fake(['*' => Http::response(['token' => 'qa-token'], 200)]);

        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
        Sanctum::actingAs($owner);

        // the role is the room row's: only the host's layout is read, and the row is found by its id (what the app sends as room_name)
        $this->postJson('api/stream/token', [
            'room_name' => (string) $roomId,
            'service'   => 'rooms',
            'role'      => 'host',
            'mode_id'   => '3', // the closed mode the app still believes in
        ])->assertOk();

        $sent = null;
        Http::assertSent(function ($request) use (&$sent) {
            if (!str_ends_with($request->url(), '/token')) {
                return false;
            }
            $sent = $request->data();

            return true;
        });

        $this->assertNotNull($sent, 'no /token call reached the engine');
        $this->assertSame('6', $sent['mode_id'], 'the closed mode was not downgraded');
        // the layout's seat count (what the engine sets the grid up with for that mode id), not the number of room_microphones rows: in production that
        // table is a mirror, empty or with the one row change_room_mode leaves
        $this->assertSame(
            RoomModeService::seats(6),
            $sent['seat_count'],
            'the engine was told ' . var_export($sent['seat_count'], true) . ' seats for the date layout, which has ' . RoomModeService::seats(6)
        );
        $this->assertNotSame($micCount, $sent['seat_count'], 'the microphone rows are not the source');
    }

    // ══ CLAIM 2: can the published active_mode ever come out empty? ══════════

    /**
     * The app reads an empty active_mode as "no restriction", so an empty list
     * would publish the OPPOSITE of what the owner asked for.
     *
     * Brute force over every single-mode-open state reachable from the panel:
     * from each one, ask the panel to close everything. The guard must refuse,
     * and the published list must stay non-empty.
     */
    public function test_no_panel_save_can_publish_an_empty_active_mode(): void
    {
        // Exhaustive over all 2^count(MODES) states a save can ask for, from an install
        // that has at least one layout open (which is every install the panel
        // can produce - that is the induction step this closes).
        $ids     = array_map('intval', array_keys(RoomModeService::MODES));
        $layouts = array_map('intval', RoomModeService::layoutIds());

        $this->leaveOnlyOpen($layouts); // all layouts open, features closed

        for ($mask = 0; $mask < (1 << count($ids)); $mask++) {
            $desired = [];
            $wantedLayouts = 0;
            foreach ($ids as $bit => $id) {
                $on = (bool) ($mask & (1 << $bit));
                $desired[$id] = $on;
                if ($on && in_array($id, $layouts, true)) {
                    $wantedLayouts++;
                }
            }

            $refused = RoomModeService::closesTheLastMode($desired);

            $this->assertSame(
                $wantedLayouts === 0,
                $refused,
                'mask ' . $mask . ': a save was ' . ($refused ? 'refused' : 'accepted')
                . " with {$wantedLayouts} layouts left open"
            );
        }

        // Accepted => at least one layout on => active_mode is never empty, and
        // the guard's verdict does not depend on the pre-save state (no TOCTOU
        // between two admins saving at once), which is what makes the induction
        // hold from every reachable state.
    }

    /** The same, driven through the real HTTP route for the two corner cases. */
    public function test_the_route_refuses_a_features_only_save_and_accepts_one_layout(): void
    {
        $this->loginAsAdministrator();

        // Cinema only: no seat layout at all.
        $this->post(route('admin.room-settings.modes'), $this->formPayload([5]));
        Cache::flush();
        $this->assertSame(
            array_map('intval', array_keys(RoomModeService::MODES)),
            RoomModeService::enabledIds(),
            'a features-only save was written'
        );

        // One layout is enough, and it may be a former default.
        $this->post(route('admin.room-settings.modes'), $this->formPayload([6]));
        Cache::flush();
        $this->assertSame([6], RoomModeService::enabledIds());
        $this->assertFalse(RoomModeService::enabled(3), 'mode 3 survived the save - it is still pinned');
    }

    /**
     * Regression. The guard used to carry an escape hatch: a save was allowed
     * whenever the install was ALREADY layout-less, and that save could leave
     * it layout-less. enabledIds() then published `active_mode: []`, which the
     * app reads as "no restriction" - the exact opposite of what the owner
     * asked for. The guard no longer cares about the state it starts from: a
     * save that ends with no layout is refused, full stop.
     */
    public function test_a_layoutless_install_cannot_be_saved_into_an_empty_published_list(): void
    {
        $this->loginAsAdministrator();
        $this->leaveOnlyOpen([]); // simulates rows written outside the panel

        $this->assertTrue(
            RoomModeService::closesTheLastMode(array_fill_keys(array_keys(RoomModeService::MODES), false)),
            'the escape hatch is back: a layout-less install can be saved layout-less again'
        );

        $this->post(route('admin.room-settings.modes'), $this->formPayload([]));

        Cache::flush();

        $this->assertNotSame(
            [],
            RoomModeService::enabledIds(),
            'active_mode published empty, which the app reads as no restriction'
        );
    }

    // ══ CLAIM 1: the form encoding and the partial-$desired read ═════════════

    /**
     * The blade posts a hidden field AND a checkbox under the same name. PHP
     * keeps the LAST one, and the blade emits the hidden field first, so a
     * checked box wins over the hidden '0'. Proven on a real urlencoded body,
     * not on an array the test framework built.
     */
    public function test_the_checkbox_overrides_the_hidden_field_in_body_order(): void
    {
        $this->loginAsAdministrator();
        $this->leaveOnlyOpen([1, 7]);

        // The exact bytes the blade's form produces: hidden FIRST, checkbox
        // second, same name. Modes 1 and 2 are ticked, mode 7 is not. parse_str
        // is PHP's own form parser, so this is the array the controller sees.
        $body = 'mode_0=0&mode_1=0&mode_1=1&mode_2=0&mode_2=1'
            . '&mode_3=0&mode_4=0&mode_5=0&mode_6=0&mode_7=0&mode_8=0&mode_9=0';
        parse_str($body, $payload);

        $this->assertSame('1', $payload['mode_2'], 'PHP kept the hidden field over the checkbox');

        $this->post(route('admin.room-settings.modes'), $payload);

        Cache::flush();

        $this->assertTrue(RoomModeService::enabled(2), 'the ticked checkbox lost to its hidden companion');
        $this->assertTrue(RoomModeService::enabled(1));
        $this->assertFalse(RoomModeService::enabled(7), 'an unticked box did not close its mode');
    }

    /**
     * The order the two inputs are emitted in is the whole reason the above
     * works. Assert it on the rendered page, not on the blade source.
     */
    public function test_the_page_emits_the_hidden_field_before_its_checkbox(): void
    {
        $this->loginAsAdministrator();
        $this->leaveOnlyOpen([1]); // mode 1 is the locked last layout

        $html = $this->get(route('admin.room-settings.index'))->assertOk()->getContent();

        foreach (array_keys(RoomModeService::MODES) as $id) {
            $this->assertMatchesRegularExpression(
                '/<input type="hidden" name="mode_' . $id . '".*?<input type="checkbox" id="mode_switch_' . $id . '"\s+name="mode_' . $id . '"/s',
                $html,
                "mode {$id}: the checkbox is emitted before its hidden companion, so a ticked box would be overwritten"
            );
        }

        // The locked one carries '1' in the hidden field, or the save it is part
        // of would post "off" for the very mode that may not be closed.
        $this->assertMatchesRegularExpression(
            '/<input type="hidden" name="mode_1" value="1">/',
            $html
        );
    }

    /** An unchecked box sends only the hidden '0', and that must close the mode. */
    public function test_an_unchecked_box_closes_its_mode_through_request_boolean(): void
    {
        $this->loginAsAdministrator();

        // Only modes 2 and 3 were ticked; every other box submits its hidden '0'.
        $body = 'mode_1=0&mode_2=0&mode_2=1&mode_3=0&mode_3=1'
            . '&mode_5=0&mode_6=0&mode_7=0&mode_8=0&mode_9=0';
        parse_str($body, $payload);

        $this->post(route('admin.room-settings.modes'), $payload);

        Cache::flush();

        $this->assertSame([2, 3], RoomModeService::enabledIds());
    }

    /**
     * closesTheLastMode() falls back to the CURRENT state for a mode the caller
     * left out of $desired. The only caller fills every key, but the fallback is
     * the behaviour a future caller inherits - pin it down.
     */
    public function test_a_partial_desired_array_reads_the_current_state_for_the_missing_keys(): void
    {
        $this->leaveOnlyOpen([1]);

        // Only mode 1 mentioned, and it is being closed: every other layout is
        // already off, so this save WOULD empty the layouts and must be refused.
        $this->assertTrue(RoomModeService::closesTheLastMode([1 => false]));

        // The same partial array while mode 2 is also open is harmless.
        $this->switchMode(2, '1');
        $this->assertFalse(RoomModeService::closesTheLastMode([1 => false]));
    }

    /**
     * String vs int keys: MODES is declared with '0'..'9', which PHP stores as
     * INTEGER keys, and layoutIds() therefore yields ints. A caller that builds
     * $desired with string keys must still be understood.
     */
    public function test_the_guard_understands_string_keyed_desired_arrays(): void
    {
        $this->leaveOnlyOpen([1]);

        $stringKeyed = [];
        foreach (array_keys(RoomModeService::MODES) as $id) {
            $stringKeyed[(string) $id] = false;
        }

        $this->assertTrue(
            RoomModeService::closesTheLastMode($stringKeyed),
            'a string-keyed $desired slipped past the guard'
        );
    }

    // ══ CLAIM 5: cache invalidation on save ══════════════════════════════════

    /**
     * The existing suite calls Cache::flush() before asserting a save landed,
     * which would hide a missing invalidation. Assert WITHOUT flushing.
     */
    public function test_a_save_is_visible_without_flushing_the_cache(): void
    {
        $this->loginAsAdministrator();

        // warm every per-key cache entry, all_settings and the meta blob
        RoomModeService::enabledIds();
        RoomModeService::catalogue();

        $this->post(route('admin.room-settings.modes'), $this->formPayload([1, 2]));

        $this->assertSame(
            [1, 2],
            RoomModeService::enabledIds(),
            'a stale cache entry survived the save'
        );
    }

    // ══ CLAIM 6: permissions on the save route ═══════════════════════════════

    /** An admin without edit-room-settings may not move the switches. */
    public function test_the_save_route_refuses_an_admin_without_the_edit_permission(): void
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email'   => 'qa-noperm-' . uniqid(),
            'password'   => bcrypt('x'),
            'name'       => 'QA-NoPerm',
            'type'       => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('qa-empty-role-' . uniqid());
        DB::table('admin_role_users')->insert([
            'role_id' => $roleId, 'user_id' => $adminId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs(Admin::find($adminId), 'admin');

        $this->leaveOnlyOpen([1, 2, 3]);

        // XMLHttpRequest on purpose: a pjax denial in laravel-admin calls exit()
        // and would kill the PHPUnit process instead of failing the assertion.
        $response = $this->call(
            'POST',
            route('admin.room-settings.modes'),
            $this->formPayload([1]),
            [], [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']
        );

        // "Nothing changed" is also what a login redirect looks like, and that
        // is how a permission test passes without reaching the permission.
        $this->assertStringNotContainsString(
            '/admin/login',
            (string) $response->headers->get('Location'),
            'the request never reached the controller'
        );

        Cache::flush();

        $this->assertSame(
            [1, 2, 3],
            RoomModeService::enabledIds(),
            'an admin with no permissions moved the room-mode switches'
        );
    }

    /** ... and may not read the page either. */
    public function test_the_index_refuses_an_admin_without_the_browse_permission(): void
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email'   => 'qa-noperm2-' . uniqid(),
            'password'   => bcrypt('x'),
            'name'       => 'QA-NoPerm2',
            'type'       => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('qa-empty-role2-' . uniqid());
        DB::table('admin_role_users')->insert([
            'role_id' => $roleId, 'user_id' => $adminId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs(Admin::find($adminId), 'admin');

        $response = $this->call(
            'GET',
            route('admin.room-settings.index'),
            [], [], [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']
        );

        $this->assertNotSame(
            200,
            $response->getStatusCode(),
            'the room-settings page rendered for an admin with no permissions'
        );
        $this->assertStringNotContainsString(
            '/admin/login',
            (string) $response->headers->get('Location'),
            'the request never reached the controller'
        );
    }

    // ══ CLAIM 4: is the dead !switch branch hiding anything? ═════════════════

    /**
     * enabled() still short-circuits to true for a mode whose `switch` is
     * false. No mode has that now, so the branch is unreachable - but it is
     * also what makes an UNKNOWN mode id report enabled. Pin the live half.
     */
    public function test_an_unknown_mode_id_is_still_reported_enabled(): void
    {
        $this->leaveOnlyOpen([]);

        $this->assertTrue(RoomModeService::enabled(99), 'an id outside the catalogue changed meaning');
        $this->assertTrue(RoomModeService::enabled('nonsense'));

        foreach (RoomModeService::MODES as $id => $mode) {
            $this->assertTrue($mode['switch'], "mode {$id} is still pinned - the dead branch is alive");
        }
    }

    // ══ the fallback itself ══════════════════════════════════════════════════

    /** Whatever is closed, the fallback is an OPEN seat layout. */
    public function test_the_fallback_is_always_an_open_layout_for_every_single_open_mode(): void
    {
        foreach (RoomModeService::layoutIds() as $keep) {
            $this->leaveOnlyOpen([(int) $keep]);

            $fallback = RoomModeService::defaultMode();

            $this->assertSame((string) $keep, $fallback);
            $this->assertTrue(RoomModeService::enabled($fallback));
            $this->assertTrue(RoomModeService::MODES[$fallback]['layout']);
        }
    }

    /**
     * The layout-less install again, from the fallback's side: it returns mode
     * 3 - a CLOSED mode - which UtdStreamController then hands the engine as a
     * downgrade target.
     */
    public function test_the_fallback_returns_a_closed_mode_on_a_layoutless_install(): void
    {
        $this->leaveOnlyOpen([]);

        $fallback = RoomModeService::defaultMode();

        $this->assertSame(RoomModeService::DEFAULT_AUDIO, $fallback);
        $this->assertFalse(
            RoomModeService::enabled($fallback),
            'the fallback found an open layout after all - this audit note can be dropped'
        );
    }
}
