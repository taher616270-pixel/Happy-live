<?php

namespace Modules\VoiceRooms\Tests\Feature\Room;

use App\Helpers\Common;
use App\Models\Admin;
use App\Models\Setting;
use Modules\VoiceRooms\Services\RoomModeService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * The Room Modes page:
 *
 *  (1) At least one mode stays open. The last open switch may not be closed,
 *      and the refusal is the SERVER's - the disabled checkbox in the blade is
 *      a hint, not the gate.
 *  (2) "No rows" keeps meaning "no restriction": an install that never opened
 *      this page publishes every mode as open, and the published list is never
 *      empty (the app reads an empty active_mode as "unrestricted").
 *  (3) Every mode carries an editable name and an uploadable image, published
 *      to the app - and a mode with no image is published as '' so the app
 *      keeps drawing the card it draws today.
 */
class RoomModeCatalogueTest extends TestCase
{
    use ProvisionsAdminRbac;
    use DatabaseTransactions;

    /** A real 1x1 PNG: Common::upload decides the extension from the BYTES. */
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->fail('requires a MySQL test database');
        }
        foreach (['settings', 'admin_users', 'admin_roles', 'admin_role_users'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->fail("required table `{$t}` missing");
            }
        }

        Cache::flush();
        $this->clearModeRows();

        // the page and the published list are tested here as the catalogue of the installed modes: every mode the rooms know is registered
        // the way its add-on registers it at boot, and the previous registry is given back after the test
        $registry = new \ReflectionProperty(RoomModeService::class, 'installed');
        $before = $registry->getValue();
        $this->beforeApplicationDestroyed(fn () => $registry->setValue(null, $before));
        foreach (array_keys(RoomModeService::MODES) as $id) {
            RoomModeService::register($id);
        }
    }

    /** The catalogue's own rows only - the rest of `settings` is left alone. */
    private function clearModeRows(): void
    {
        $keys = [];
        foreach (array_keys(RoomModeService::MODES) as $id) {
            $keys[] = RoomModeService::settingKey($id);
            $keys[] = RoomModeService::nameKey($id);
            $keys[] = RoomModeService::imageKey($id);
        }
        // Mode 0 left the catalogue; its rows still exist on installs that
        // predate that, and the migrations below are tested against them.
        array_push($keys, 'room_mode_0', 'room_mode_name_0', 'room_mode_image_0');
        Setting::whereIn('key', $keys)->delete();

        Cache::flush();
    }

    private function setRow(string $key, string $value): void
    {
        Setting::updateOrCreate(['key' => $key], ['value' => $value]);
        Cache::forget($key);
        Cache::forget('all_settings');
        RoomModeService::forgetMeta();
    }

    private function loginAsAdministrator(): void
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email'   => 'qa-modes-' . uniqid(),
            'password'   => bcrypt('x'),
            'name'       => 'QA-Modes',
            // 'employee' is the type the platform panel owns (AuthenticateWeb::PORTALS);
            // any other type is force-logged-out at /admin and the post would
            // silently land on the login redirect.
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

        // actingAs on the 'admin' guard, NOT Admin::guard()->login(): the
        // latter authenticates this process, not the test HTTP request, and the
        // posts below then silently land on the login redirect - which is
        // exactly how a guard test passes while testing nothing.
        $this->actingAs(Admin::find($adminId), 'admin');
    }

    /** Every switchable mode off except $keepOn, as the form would post it. */
    private function formPayload(array $on): array
    {
        $payload = [];
        foreach (array_keys(RoomModeService::switchable()) as $id) {
            $payload['mode_' . $id] = in_array((int) $id, $on, true) ? '1' : '0';
        }

        return $payload;
    }

    // ── (1) the last open mode ──────────────────────────────────────────────

    public function test_the_server_refuses_a_save_that_closes_the_last_open_mode(): void
    {
        $this->loginAsAdministrator();

        // Only mode 1 is left on.
        foreach (array_keys(RoomModeService::switchable()) as $id) {
            if ((int) $id !== 1) {
                $this->setRow(RoomModeService::settingKey($id), '0');
            }
        }
        $this->assertSame([1], array_map('intval', RoomModeService::enabledSwitchableIds()));

        // The blade disables that switch; this request is what a client that
        // ignores the blade posts.
        $response = $this->post(route('admin.room-settings.modes'), $this->formPayload([]));

        // "Nothing changed" is also what a login redirect looks like, and that
        // is how a guard test passes without ever reaching the guard.
        $this->assertStringNotContainsString(
            '/admin/login',
            (string) $response->headers->get('Location'),
            'the request never reached the controller'
        );

        Cache::flush();
        $this->assertSame(
            [1],
            array_map('intval', RoomModeService::enabledSwitchableIds()),
            'the last open mode was closed by the server'
        );
        $this->assertNotSame('0', Setting::where('key', RoomModeService::settingKey(1))->value('value'));
    }

    public function test_closing_any_other_mode_still_works(): void
    {
        $this->loginAsAdministrator();

        $this->post(route('admin.room-settings.modes'), $this->formPayload([1, 2]))
            ->assertRedirect();

        Cache::flush();
        $this->assertSame([1, 2], array_map('intval', RoomModeService::enabledSwitchableIds()));
    }

    /**
     * An install that was already all-off (only reachable before this guard)
     * must stay editable: this save closes no "last" mode, it is the one that
     * reopens one.
     */
    public function test_an_already_all_off_install_can_still_be_saved(): void
    {
        $this->loginAsAdministrator();

        foreach (array_keys(RoomModeService::switchable()) as $id) {
            $this->setRow(RoomModeService::settingKey($id), '0');
        }
        $this->assertSame([], RoomModeService::enabledSwitchableIds());

        $this->post(route('admin.room-settings.modes'), $this->formPayload([6]));

        Cache::flush();
        $this->assertSame([6], array_map('intval', RoomModeService::enabledSwitchableIds()));
    }

    /**
     * The name box must redraw the OWNER'S name, not the stream name.
     *
     * Regression: the owner renamed the 9-seat mode to
     * "Mode 9", the row saved, and the box still showed "topCenter". The page
     * built its rows with `$mode + [...]`, and PHP's union operator keeps the
     * LEFT value for a key present on both - MODES already carries a `name`
     * (the stream name). So the saved name was dropped on render, and since the
     * box is what the next save posts, saving any other field on the page
     * wrote the stream name back over the owner's choice.
     */
    public function test_the_name_box_shows_the_saved_name_not_the_stream_name(): void
    {
        $this->loginAsAdministrator();

        $this->setRow(RoomModeService::nameKey(3), 'Mode 9');

        $html = $this->get(route('admin.room-settings.index'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression(
            '/name="mode_name_3"[^>]*value="Mode 9"/s',
            $html,
            'the box redrew the stream name over the name the owner saved'
        );
        $this->assertDoesNotMatchRegularExpression(
            '/name="mode_name_3"[^>]*value="topCenter"/s',
            $html
        );
    }

    /** A mode the owner never renamed keeps an EMPTY box, so the placeholder
     *  shows the shipped label instead of a stream name the owner never chose. */
    public function test_an_unnamed_mode_renders_an_empty_name_box(): void
    {
        $this->loginAsAdministrator();

        $html = $this->get(route('admin.room-settings.index'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression(
            '/name="mode_name_2"[^>]*value=""/s',
            $html,
            'an untouched mode pre-filled its box, so saving would store a name the owner never typed'
        );
    }

    /** The panel locks the last switch too - and the page still renders. */
    public function test_the_page_locks_the_switch_of_the_last_open_mode(): void
    {
        $this->loginAsAdministrator();

        foreach (array_keys(RoomModeService::switchable()) as $id) {
            if ((int) $id !== 1) {
                $this->setRow(RoomModeService::settingKey($id), '0');
            }
        }

        $html = $this->get(route('admin.room-settings.index'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression(
            '/name="mode_1"[^>]*value="1"[^>]*\s+disabled/s',
            $html,
            'the last open mode is still switchable in the panel'
        );
        $this->assertStringContainsString('name="mode_name_1"', $html);
        $this->assertStringContainsString('name="mode_image_1"', $html);
    }

    // ── (2) no rows = no restriction ────────────────────────────────────────

    public function test_an_install_with_no_rows_publishes_every_mode_as_open(): void
    {
        $this->assertSame(
            array_map('intval', array_keys(RoomModeService::modes())),
            RoomModeService::enabledIds()
        );

        foreach (RoomModeService::catalogue() as $mode) {
            $this->assertTrue($mode['enabled'], 'mode ' . $mode['id'] . ' reported closed on a virgin install');
        }
    }

    /**
     * The app reads an EMPTY active_mode as "no restriction" - closing
     * everything would therefore publish the OPPOSITE of what was set. The default layouts used to be pinned open to make that unreachable;
     * every mode has a switch now, so what keeps the list
     * non-empty is the guard, and this proves the guard is what does it.
     */
    public function test_the_panel_refuses_the_save_that_would_empty_the_published_list(): void
    {
        $closeEverything = array_fill_keys(array_keys(RoomModeService::modes()), false);

        $this->assertTrue(
            RoomModeService::closesTheLastMode($closeEverything),
            'closing every mode was accepted - active_mode would publish empty, which the app reads as no restriction'
        );

        // ... and closing every LAYOUT is refused even while Cinema stays on:
        // it runs inside a room, so it is not somewhere to sit.
        $layoutsOnly = [];
        foreach (RoomModeService::modes() as $id => $mode) {
            $layoutsOnly[$id] = !$mode['layout'];
        }

        $this->assertTrue(
            RoomModeService::closesTheLastMode($layoutsOnly),
            'every seat layout was closed while only in-room features stayed on'
        );
    }

    /**
     * The other half of the rule: a default layout is now an ordinary
     * mode. Closing mode 3 is accepted as long as another layout is open -
     * this is the exact case the old pinning made impossible.
     */
    public function test_a_default_layout_closes_when_another_layout_stays_open(): void
    {
        $desired = array_fill_keys(array_keys(RoomModeService::modes()), false);
        $desired['1'] = true;

        $this->assertFalse(RoomModeService::closesTheLastMode($desired));

        $this->setRow(RoomModeService::settingKey(3), '0');

        $this->assertFalse(RoomModeService::enabled(3), 'mode 3 still reported open after being switched off');
        $this->assertNotContains(3, RoomModeService::enabledIds());
    }

    /**
     * app-check derives active_mode from the catalogue's `enabled` flags rather
     * than calling enabledIds() a second time; the two must never disagree.
     */
    public function test_the_catalogue_flags_agree_with_the_published_active_mode(): void
    {
        $this->setRow(RoomModeService::settingKey(5), '0');
        $this->setRow(RoomModeService::settingKey(9), '0');

        $derived = array_values(array_column(
            array_filter(RoomModeService::catalogue(), fn(array $m) => $m['enabled']),
            'id'
        ));

        $this->assertSame(RoomModeService::enabledIds(), $derived);
        $this->assertNotContains(5, $derived);
    }

    // ── (3) name + image ────────────────────────────────────────────────────

    /** The room_modes block exactly as the app receives it on cold start. */
    private function publishedRoomModes(): \Illuminate\Support\Collection
    {
        $uri = 'api/' . trim(config('app.api_prefix') . '/config/app-check', '/');

        return collect($this->postJson($uri)->assertOk()->json('room_modes'))->keyBy('id');
    }

    /**
     * An unnamed mode is published with name '' and image ''. The app reads a
     * non-empty name as the OWNER'S name and draws it as-is, so publishing the
     * English catalogue label ("Party - 16 seats", "Cinema") showed Arabic
     * users English text in place of the app's own translated name.
     */
    public function test_a_mode_nobody_named_is_published_with_an_empty_name_and_image(): void
    {
        $published = $this->publishedRoomModes();

        $this->assertSame(array_map('intval', array_keys(RoomModeService::modes())), $published->keys()->all());
        foreach ($published as $id => $mode) {
            $this->assertSame('', $mode['name'], "mode {$id} was published with a name nobody set");
            $this->assertSame('', $mode['image'], "mode {$id} gained an image nobody uploaded");
        }
    }

    /** An empty name row behaves exactly like a missing one. */
    public function test_an_empty_name_row_is_published_as_no_name(): void
    {
        $this->setRow(RoomModeService::nameKey(1), '');
        $this->setRow(RoomModeService::imageKey(1), '');

        $this->assertSame('', $this->publishedRoomModes()[1]['name']);
        $this->assertNull(RoomModeService::image(1));
    }

    /** The owner's name reaches the app character for character, the 9-seat "Mod 9" included. */
    public function test_the_owners_name_is_published_exactly(): void
    {
        $this->setRow(RoomModeService::nameKey(3), 'Mod 9');
        $this->setRow(RoomModeService::nameKey(5), '  سينما  ');

        $published = $this->publishedRoomModes();

        $this->assertSame('Mod 9', $published[3]['name']);
        $this->assertSame('سينما', $published[5]['name']);
        $this->assertSame('', $published[1]['name']);
    }

    public function test_the_catalogue_publishes_the_admin_name_and_image_url(): void
    {
        $this->setRow(RoomModeService::nameKey(1), 'حفلة');
        $this->setRow(RoomModeService::imageKey(1), 'images/party-card.png');

        $party = collect(RoomModeService::catalogue())->firstWhere('id', 1);

        $this->assertSame('حفلة', $party['name']);
        $this->assertSame(getImagePath('images/party-card.png'), $party['image']);
    }

    public function test_saving_the_page_stores_the_uploaded_image_and_the_name(): void
    {
        $this->loginAsAdministrator();
        Storage::fake(Common::webDisk());

        $file = UploadedFile::fake()->createWithContent('card.png', base64_decode(self::PNG));

        $this->post(
            route('admin.room-settings.modes'),
            $this->formPayload([1, 2]) + ['mode_name_1' => 'حفلة', 'mode_image_1' => $file]
        );

        Cache::flush();
        $stored = Setting::where('key', RoomModeService::imageKey(1))->value('value');

        $this->assertNotEmpty($stored, 'the uploaded card image was not stored');
        Storage::disk(Common::webDisk())->assertExists(str_replace('\\', '/', $stored));
        $this->assertSame('حفلة', RoomModeService::customName(1));
    }

    // ── (4) the 9-seat mode is an audio mode like any other ─

    /**
     * Live streams have no room modes, so the page draws audio modes only: the
     * 9-seat mode is an ordinary row with ONE switch. The old "البث" switch
     * (mode 0) had no effect on anything and told the owner it closed a
     * layout in live streams.
     */
    public function test_the_page_draws_the_nine_seat_mode_as_an_ordinary_row(): void
    {
        $this->loginAsAdministrator();

        $html = $this->get(route('admin.room-settings.index'))->assertOk()->getContent();

        $this->assertSame(count(RoomModeService::modes()), preg_match_all('~<details\s+class="pnl-fold"~', $html));
        foreach (array_keys(RoomModeService::modes()) as $id) {
            $this->assertSame(1, preg_match_all('~<input type="checkbox" id="mode_switch_' . $id . '"\s+name="mode_' . $id . '"~', $html), "mode {$id} does not have exactly one switch");
            $this->assertStringContainsString('name="mode_name_' . $id . '"', $html);
            $this->assertStringContainsString('name="mode_image_' . $id . '"', $html);
        }
        $this->assertStringNotContainsString('name="mode_0"', $html);
        $this->assertStringNotContainsString('name="mode_name_0"', $html);
        $this->assertStringNotContainsString('name="mode_image_0"', $html);
        $this->assertStringNotContainsString('البث', $html);
    }

    /** The app is never told about a mode 0: it never registered one. */
    public function test_the_published_catalogue_has_no_mode_0(): void
    {
        $this->setRow('room_mode_0', '1');
        $this->setRow('room_mode_name_0', 'Mode 9');

        $this->assertNotContains(0, array_column(RoomModeService::catalogue(), 'id'));
        $this->assertNotContains(0, RoomModeService::enabledIds());
    }

    /** A stale "0 = off" row is harmless: it closes nothing, not even mode 3. */
    public function test_a_stale_mode_0_switch_closes_nothing(): void
    {
        $this->setRow('room_mode_0', '0');

        $this->assertTrue(RoomModeService::enabled(3));
        $this->assertSame(array_map('intval', array_keys(RoomModeService::modes())), RoomModeService::enabledIds());
        $this->assertFalse(RoomModeService::isBlocked(3));
    }

    /** Mode 3's name and picture are its own: nothing is borrowed from a mode 0 row any more. */
    public function test_mode_3_publishes_its_own_name_and_picture(): void
    {
        $this->setRow(RoomModeService::nameKey(3), 'Mod 9');
        $this->setRow(RoomModeService::imageKey(3), 'images/mode-9.jpg');
        $this->setRow('room_mode_name_0', 'Stale live name');
        $this->setRow('room_mode_image_0', 'images/stale-live.jpg');

        $nine = collect(RoomModeService::catalogue())->firstWhere('id', 3);

        $this->assertSame('Mod 9', $nine['name']);
        $this->assertSame(getImagePath('images/mode-9.jpg'), $nine['image']);
    }

    /** Posts the page exactly as it was rendered: every name box, every switch on. */
    private function postThePageAsRendered(string $html, array $extra = []): void
    {
        preg_match_all('/name="(mode_name_\d+)"[^>]*value="([^"]*)"/s', $html, $boxes, PREG_SET_ORDER);

        $posted = $this->formPayload(array_map('intval', array_keys(RoomModeService::modes())));
        foreach ($boxes as [, $field, $value]) {
            $posted[$field] = html_entity_decode($value);
        }

        $this->post(route('admin.room-settings.modes'), array_merge($posted, $extra))->assertRedirect();
        Cache::flush();
    }

    /** Saving the page as drawn keeps the 9-seat name and picture, and writes nothing for mode 0. */
    public function test_saving_the_page_keeps_the_nine_seat_name_and_picture(): void
    {
        $this->loginAsAdministrator();
        $this->setRow(RoomModeService::nameKey(3), 'Mod 9');
        $this->setRow(RoomModeService::imageKey(3), 'images/mode-9.jpg');

        $html = $this->get(route('admin.room-settings.index'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/name="mode_name_3"[^>]*value="Mod 9"/s', $html);

        $this->postThePageAsRendered($html, ['mode_0' => '0', 'mode_name_0' => 'x']);

        $this->assertSame('Mod 9', RoomModeService::customName(3));
        $this->assertSame('images/mode-9.jpg', RoomModeService::image(3));
        foreach (['room_mode_0', 'room_mode_name_0', 'room_mode_image_0'] as $key) {
            $this->assertFalse(Setting::where('key', $key)->exists(), "{$key} was written");
        }
    }

    public function test_an_image_uploaded_on_the_nine_seat_row_lands_on_mode_3(): void
    {
        $this->loginAsAdministrator();
        Storage::fake(Common::webDisk());
        $this->setRow(RoomModeService::imageKey(3), 'images/old.png');

        $html = $this->get(route('admin.room-settings.index'))->assertOk()->getContent();
        $file = UploadedFile::fake()->createWithContent('card.png', base64_decode(self::PNG));
        $this->postThePageAsRendered($html, ['mode_image_3' => $file]);

        $stored = RoomModeService::image(3);
        $this->assertNotNull($stored);
        $this->assertNotSame('images/old.png', $stored);
        $this->assertFalse(Setting::where('key', 'room_mode_image_0')->exists());
    }

    // ── (4b) the migration that takes mode 0 off the live stream ────────────

    private function runLiveModeMigration(): void
    {
        (require self::migration('2026_09_17_100000_move_the_nine_seat_mode_name_and_picture_off_the_live_stream.php'))->up();
    }

    /** An install as the twin saves left it: the owner's "Mod 9" and picture on mode 0, '' on mode 3. */
    #[Group('needs:RoomMode8')]
    public function test_the_live_mode_migration_moves_the_name_and_picture_onto_mode_3(): void
    {
        $this->setRow('room_mode_name_0', 'Mod 9');
        $this->setRow('room_mode_image_0', 'images/mode-9.jpg');
        $this->setRow(RoomModeService::nameKey(3), '');
        $this->setRow(RoomModeService::imageKey(3), '');
        $this->setRow('room_mode_0', '0');
        $this->assertSame('', RoomModeService::customName(3)); // warm meta()
        $this->assertSame('0', getSettingCash('room_mode_0')); // warm the switch cache

        $this->runLiveModeMigration();

        // No manual cache flush: the migration has to have done it.
        $nine = collect(RoomModeService::catalogue())->firstWhere('id', 3);
        $this->assertSame('Mod 9', $nine['name']);
        $this->assertSame(getImagePath('images/mode-9.jpg'), $nine['image']);
        foreach (['room_mode_0', 'room_mode_name_0', 'room_mode_image_0'] as $key) {
            $this->assertFalse(Setting::where('key', $key)->exists(), "{$key} survived");
        }
        $this->assertNull(getSettingCash('room_mode_0'));
    }

    #[Group('needs:RoomMode8')]
    public function test_the_live_mode_migration_moves_into_missing_mode_3_rows(): void
    {
        $this->setRow('room_mode_name_0', 'Mod 9');
        $this->setRow('room_mode_image_0', 'images/mode-9.jpg');

        $this->runLiveModeMigration();

        $this->assertSame(1, Setting::where('key', RoomModeService::nameKey(3))->count());
        $this->assertSame('Mod 9', Setting::where('key', RoomModeService::nameKey(3))->value('value'));
        $this->assertSame('images/mode-9.jpg', Setting::where('key', RoomModeService::imageKey(3))->value('value'));
    }

    /** What mode 3 already showed wins: its own value is never overwritten. */
    #[Group('needs:RoomMode8')]
    public function test_the_live_mode_migration_keeps_a_value_mode_3_already_has(): void
    {
        $this->setRow('room_mode_name_0', 'Live name');
        $this->setRow(RoomModeService::nameKey(3), 'Audio name');

        $this->runLiveModeMigration();

        $this->assertSame('Audio name', Setting::where('key', RoomModeService::nameKey(3))->value('value'));
        $this->assertFalse(Setting::where('key', 'room_mode_name_0')->exists());
    }

    #[Group('needs:RoomMode8')]
    public function test_the_live_mode_migration_is_idempotent_and_touches_nothing_else(): void
    {
        $this->setRow('room_mode_name_0', 'Mod 9');
        $this->setRow(RoomModeService::settingKey(5), '0');
        $this->setRow(RoomModeService::nameKey(1), 'Party');

        $this->runLiveModeMigration();
        $this->runLiveModeMigration();

        $this->assertSame('Mod 9', Setting::where('key', RoomModeService::nameKey(3))->value('value'));
        $this->assertSame(1, Setting::where('key', RoomModeService::nameKey(3))->count());
        $this->assertSame('0', Setting::where('key', RoomModeService::settingKey(5))->value('value'));
        $this->assertSame('Party', Setting::where('key', RoomModeService::nameKey(1))->value('value'));
        $this->assertFalse(Setting::where('key', RoomModeService::settingKey(3))->exists(), 'an untouched switch gained a row');
    }

    /**
     * Mode 0 counted as the "one open layout" the panel guaranteed. An install
     * where it was the last one would be left with no audio layout at all.
     */
    #[Group('needs:RoomMode8')]
    public function test_the_live_mode_migration_reopens_mode_3_when_mode_0_was_the_last_open_layout(): void
    {
        $this->setRow('room_mode_0', '1');
        foreach (RoomModeService::layoutIds() as $id) {
            $this->setRow(RoomModeService::settingKey($id), '0');
        }
        $this->setRow(RoomModeService::settingKey(5), '0');
        $this->assertFalse(RoomModeService::enabled(3)); // warm the switch cache

        $this->runLiveModeMigration();

        $this->assertTrue(RoomModeService::enabled(3));
        $this->assertSame([3], RoomModeService::enabledIds());
    }

    #[Group('needs:RoomMode8')]
    public function test_the_live_mode_migration_leaves_closed_mode_3_closed_while_another_layout_is_open(): void
    {
        $this->setRow('room_mode_0', '1');
        $this->setRow(RoomModeService::settingKey(3), '0');

        $this->runLiveModeMigration();

        $this->assertFalse(RoomModeService::enabled(3));
    }

    // ── (4c) the earlier twin migration, still run on every fresh install ───

    private function runTwinPictureMigration(): void
    {
        (require self::migration('2026_09_16_220000_keep_one_name_and_picture_for_the_twin_room_modes.php'))->up();
    }

    public function test_the_twin_migration_drops_the_audio_picture_when_both_have_one(): void
    {
        $this->setRow('room_mode_image_0', 'images/live.png');
        $this->setRow(RoomModeService::imageKey(3), 'images/audio.png');

        $this->runTwinPictureMigration();

        $this->assertSame('images/live.png', Setting::where('key', 'room_mode_image_0')->value('value'));
        $this->assertFalse(Setting::where('key', RoomModeService::imageKey(3))->exists());
    }

    public function test_the_twin_migration_moves_an_audio_only_picture_to_mode_0(): void
    {
        $this->setRow('room_mode_image_0', '');
        $this->setRow(RoomModeService::imageKey(3), 'images/audio.png');

        $this->runTwinPictureMigration();

        $this->assertSame('images/audio.png', Setting::where('key', 'room_mode_image_0')->value('value'));
        $this->assertFalse(Setting::where('key', RoomModeService::imageKey(3))->exists());
    }

    public function test_the_twin_migration_moves_into_a_missing_mode_0_row(): void
    {
        $this->setRow(RoomModeService::imageKey(3), 'images/audio.png');

        $this->runTwinPictureMigration();

        $this->assertSame(1, Setting::where('key', 'room_mode_image_0')->count());
        $this->assertFalse(Setting::where('key', RoomModeService::imageKey(3))->exists());
    }

    /** Run in order, the two migrations leave the value where the app reads it: mode 3. */
    #[Group('needs:RoomMode8')]
    public function test_the_twin_then_live_migrations_end_with_the_value_on_mode_3(): void
    {
        $this->setRow(RoomModeService::nameKey(3), 'Audio only');
        $this->setRow(RoomModeService::imageKey(3), 'images/audio.png');

        $this->runTwinPictureMigration();
        $this->runLiveModeMigration();

        $this->assertSame('Audio only', RoomModeService::customName(3));
        $this->assertSame('images/audio.png', RoomModeService::image(3));
        $this->assertFalse(Setting::where('key', 'room_mode_name_0')->exists());
    }

    // ── (5) the names the panel bug wrote ───────────────────────────────────

    private function runNameCleanupMigration(): void
    {
        (require self::migration('2026_09_16_200000_drop_room_mode_names_written_by_the_panel_bug.php'))->up();
    }

    public function test_the_migration_deletes_exactly_the_internal_names_the_bug_wrote(): void
    {
        // The rows as measured on an install.
        $this->setRow('room_mode_name_0', 'Mode 9');
        $this->setRow('room_mode_image_0', 'images/mode-9.jpg');
        foreach (['3' => 'topCenter', '4' => 'game', '5' => 'cinema', '6' => 'seats2', '7' => 'seats22', '8' => 'eight', '9' => 'seats8'] as $id => $name) {
            $this->setRow(RoomModeService::nameKey($id), $name);
        }
        // Names an owner could have chosen. The settings collation is
        // case-insensitive, so an SQL `=` would have deleted "Party".
        $this->setRow(RoomModeService::nameKey(1), 'Party');
        $this->setRow(RoomModeService::nameKey(2), 'seats12 ');

        // Warm the caches the app reads through.
        $this->assertSame('topCenter', RoomModeService::customName(3));
        $this->assertSame('game', getSettingCash(RoomModeService::nameKey(4)));

        $this->runNameCleanupMigration();

        foreach (['3', '4', '5', '6', '7', '8', '9'] as $id) {
            $this->assertFalse(
                Setting::where('key', RoomModeService::nameKey($id))->exists(),
                "room_mode_name_{$id} still holds the internal name"
            );
        }
        $this->assertSame('Mode 9', Setting::where('key', 'room_mode_name_0')->value('value'));
        $this->assertSame('Party', Setting::where('key', RoomModeService::nameKey(1))->value('value'));
        $this->assertSame('seats12 ', Setting::where('key', RoomModeService::nameKey(2))->value('value'));
        $this->assertSame('images/mode-9.jpg', Setting::where('key', 'room_mode_image_0')->value('value'));

        // No manual cache flush here: the migration has to have done it.
        $this->assertNull(getSettingCash(RoomModeService::nameKey(4)));
        $catalogue = collect(RoomModeService::catalogue())->keyBy('id');
        $this->assertSame('', $catalogue[3]['name']);
        $this->assertSame('', $catalogue[5]['name']);
    }

    public function test_the_migration_deletes_the_internal_name_stored_on_mode_0_too(): void
    {
        $this->setRow('room_mode_name_0', 'topCenter');
        $this->setRow(RoomModeService::nameKey(3), 'Mode 9');

        $this->runNameCleanupMigration();

        $this->assertFalse(Setting::where('key', 'room_mode_name_0')->exists());
        $this->assertSame('Mode 9', Setting::where('key', RoomModeService::nameKey(3))->value('value'));
    }

    // ── (6) Game (mode 4) is gone ───────────────────────

    /** The page lists what a user can actually pick: 11 rows (the default layout and the ten add-on modes), the same as the app. */
    public function test_the_page_has_no_game_row_and_matches_the_app(): void
    {
        $this->loginAsAdministrator();

        $html = $this->get(route('admin.room-settings.index'))->assertOk()->getContent();

        $this->assertSame(count(RoomModeService::modes()), preg_match_all('~<details\s+class="pnl-fold"~', $html));
        $this->assertStringNotContainsString('name="mode_4"', $html);
        $this->assertStringNotContainsString('name="mode_name_4"', $html);
        $this->assertStringNotContainsString('name="mode_image_4"', $html);
    }

    public function test_the_published_catalogue_has_no_mode_4(): void
    {
        $this->assertNotContains(4, array_column(RoomModeService::catalogue(), 'id'));
        $this->assertNotContains(4, RoomModeService::enabledIds());
    }

    /** A save of the page neither reads nor writes anything for mode 4. */
    public function test_saving_the_page_writes_no_mode_4_rows(): void
    {
        $this->loginAsAdministrator();

        $this->post(
            route('admin.room-settings.modes'),
            $this->formPayload([1, 2]) + ['mode_4' => '1', 'mode_name_4' => 'Game']
        )->assertRedirect();

        foreach (['room_mode_4', 'room_mode_name_4', 'room_mode_image_4'] as $key) {
            $this->assertFalse(Setting::where('key', $key)->exists(), "{$key} was written");
        }
    }

    #[Group('needs:GamesUtd')]
    public function test_the_game_migration_deletes_exactly_the_mode_4_rows(): void
    {
        // An install after the name cleanup, plus the two rows it never had.
        $this->setRow('room_mode_4', '1');
        $this->setRow('room_mode_name_4', 'Game');
        $this->setRow('room_mode_image_4', 'images/game.png');
        $this->setRow(RoomModeService::settingKey(5), '1');
        $this->setRow(RoomModeService::nameKey(5), 'Cinema');
        $this->assertSame('1', getSettingCash('room_mode_4'));

        (require self::migration('2026_09_16_210000_drop_the_game_room_mode_settings.php'))->up();

        foreach (['room_mode_4', 'room_mode_name_4', 'room_mode_image_4'] as $key) {
            $this->assertFalse(Setting::where('key', $key)->exists(), "{$key} survived");
        }
        $this->assertNull(getSettingCash('room_mode_4'), 'the cached switch still answers');
        $this->assertSame('1', Setting::where('key', RoomModeService::settingKey(5))->value('value'));
        $this->assertSame('Cinema', Setting::where('key', RoomModeService::nameKey(5))->value('value'));
    }

    /** A migration by name: still in database/migrations, or moved into the module that owns it (same name, same bytes). */
    private static function migration(string $name): string
    {
        $candidates = array_merge([base_path('database/migrations/' . $name)], glob(base_path('Modules/*/Database/Migrations/' . $name)) ?: []);
        foreach ($candidates as $path) {
            if (is_file($path)) {
                return $path;
            }
        }
        throw new \RuntimeException("migration {$name} not found");
    }
}
