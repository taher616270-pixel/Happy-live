<?php

namespace Modules\VoiceRooms\Tests\Feature\Portal;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * /rooms and /live-rooms exist as the admin
 * panel's own controllers (RoomController 1280 lines, LiveStreamController 709) next to
 * the traits Region and Country already share (RoomsPortalTrait, LiveStreamsPortalTrait).
 * Before the admin copies move onto those traits this pins - against a fixture written
 * from the controllers as they were (ROOM_SCREENS_WRITE=1 regenerates it on purpose) -
 * what each of the six screens (admin, region, country x rooms, live-rooms) does:
 * the grid under every filter tab (status, the order of the rows, the tab header), the
 * show page and its second page of visitors, the edit and create forms, and what
 * store/update/destroy do to an own room, a room of another country, and (region) to a
 * read-only screen.
 */
#[Group('needs:AdminPositions')]
#[Group('needs:RoomPk')]
#[Group('needs:Vip')]
class RoomScreensCharacterizationTest extends TestCase
{
    use \Modules\VoiceRooms\Tests\Support\RequiresFeatures;

    use DatabaseTransactions;
    use ProvisionsAdminRbac;
    use \Modules\Vip\Tests\Support\GrantsBehaviourByVip;

    private const FIXTURE = __DIR__ . '/../../Fixtures/room-screens.json';

    private const COUNTRY = 973001;
    private const FOREIGN_COUNTRY = 973002;

    /** screen key => [url prefix, permission group the account holds] */
    private const SCREENS = [
        'admin_rooms' => ['/admin/rooms', 'admin'],
        'region_rooms' => ['/region/rooms', 'region'],
        'country_rooms' => ['/country/rooms', 'country'],
    ];

    private const FILTERS = ['all', 'popular', 'last_create', 'pk', 'party', 'trend', 'top_gift', 'close_room', 'hide_room', 'country', 'recently', 'interested'];

    /** @var array<string, int> room label => id */
    private array $rooms = [];
    private array $accounts = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireFeatures('AdminPositions', 'RoomPk', 'Vip');

        Cache::flush();

        // Other suites commit rooms of their own (QA-NEARBY-..., QA-ROOMBOOM-...) and a grid lists whatever the table holds:
        // page 1 of the admin grid held those rows in one run and not in the next. Inside this test's transaction the
        // table starts empty (the rollback gives the rows back).
        \Illuminate\Support\Facades\Schema::disableForeignKeyConstraints();
        DB::table('rooms')->delete();
        // The panel header lists the region managers and the countries; other suites leave those behind too ("Unified login").
        DB::table('admin_users')->whereIn('type', ['region', 'sub_region', 'country', 'sub_country'])->delete();
        DB::table('region_countries')->delete();
        // the header's country list too: a country left in a database ('QA' in mine) would change every page hash
        DB::table('countries')->delete();
        DB::table('regions')->delete();
        // the edit-room modal lists every room category: a seeded database ships its own ("General", "Party") that an empty one has not
        DB::table('room_categories')->delete();
        \Illuminate\Support\Facades\Schema::enableForeignKeyConstraints();

        $this->seed_();
    }

    private function user(int $id, string $name, int $countryId): void
    {
        User::factory()->create(['id' => $id, 'name' => $name]);
        DB::table('users')->where('id', $id)->update(['uid' => 900000000 + $id, 'country_id' => $countryId]);
    }

    private function room(string $label, int $id, int $ownerId, array $extra = []): void
    {
        $this->rooms[$label] = $id;
        DB::table('rooms')->insert(array_merge([
            'id' => $id, 'numid' => '7' . $id, 'uid' => $ownerId, 'room_status' => '1', 'room_name' => 'QA-RS-' . $label, 'type' => 'audio',
            'is_live' => 1, 'pin' => 0, 'max_admin' => 5, 'session' => 0, 'created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00',
        ], $extra));
    }

    private function seed_(): void
    {
        foreach ([self::COUNTRY => 'A', self::FOREIGN_COUNTRY => 'B'] as $id => $tag) {
            DB::table('countries')->insert([
                'id' => $id, 'name' => 'QA-RS-COUNTRY-' . $tag, 'e_name' => 'QA-RS-COUNTRY-' . $tag, 'status' => 1, 'coins' => 0,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $this->user(971001, 'QA-RS-OWNER-1', self::COUNTRY);
        $this->user(971002, 'QA-RS-OWNER-2', self::COUNTRY);
        $this->user(971003, 'QA-RS-OWNER-3', self::COUNTRY);
        $this->user(971004, 'QA-RS-FOREIGN-OWNER', self::FOREIGN_COUNTRY);

        $catId = 975001; DB::table('room_categories')->insert(['id' => $catId, 'name' => 'QA-RS-CAT', 'type' => 'party', 'enable' => 1, 'parent_id' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $recent = fn (int $hours) => now()->subHours($hours)->format('Y-m-d H:i:s');

        // audio rooms (the /rooms screens) ...
        $this->room('LIVE-TOP', 972001, 971001, ['pin' => 1, 'is_top' => 1, 'session' => 40, 'room_class' => $catId, 'room_type' => $catId, 'room_admin' => '971002', 'microphone' => '971010,0,971011', 'created_at' => $recent(1)]);
        $this->room('LIVE-TOPROOM', 972002, 971002, ['top_room' => 1, 'session' => 5, 'hour_hot' => 9, 'created_at' => $recent(2)]);
        $this->room('CLOSED', 972004, 971001, ['room_status' => '0', 'is_live' => 0, 'created_at' => $recent(30)]);
        $this->room('NOT-LIVE', 972005, 971002, ['is_live' => 0, 'pin' => 1, 'created_at' => $recent(100)]);
        $this->room('FOREIGN-LIVE', 972006, 971004, ['pin' => 1]);
        $this->room('FOREIGN-CLOSED', 972007, 971004, ['room_status' => '0', 'is_live' => 0]);
        // the rows that tell the old order from the API-matching one: a room with status 2 and one with more heat
        $this->room('AUD-S2', 972012, 971003, ['room_status' => '2', 'pin' => 1, 'created_at' => $recent(7)]);
        $this->room('AUD-HOT', 972013, 971003, ['hour_hot' => 50, 'created_at' => $recent(8)]);
        foreach ([972001] as $roomId) {
            DB::table('pks')->insert(['id' => 977000 + $roomId % 100, 'room_id' => $roomId, 'status' => 1, 'start_at' => now()->subMinute(), 'end_at' => now()->addHour(), 'created_at' => now(), 'updated_at' => now()]);
        }
        foreach ([972004] as $roomId) {
            DB::table('bans_rooms')->insert(['room_id' => $roomId, 'duration' => 100, 'created_at' => now(), 'updated_at' => now()]);
        }
        // the owner hides his room (privilege 16): held through a running VIP whose level carries it, a behaviour pack grants nothing any more
        $this->grantBehaviourByVip(971003, [16]);
        foreach ([[971001, 500], [971002, 30]] as [$owner, $price]) {
            DB::table('gift_logs')->insert(['id' => 976000 + $owner % 10, 'giftId' => 1, 'giftName' => 'QA', 'receiver_obtain' => 0, 'roomowner_id' => $owner, 'giftNum' => 1, 'giftPrice' => $price, 'sender_id' => 971101, 'receiver_id' => $owner, 'created_at' => now(), 'updated_at' => now()]);
        }
        // the rooms the write cases may destroy, one per screen so each starts from a room
        foreach (['A', 'B', 'C', 'D', 'E', 'F', 'G'] as $i => $k) {
            $this->room('OWN-' . $k, 972020 + $i, 971003);
            $this->room('FOREIGN-' . $k, 972040 + $i, 971004);
        }

        // 17 visitors of the first room: page 2 exists; some hold a microphone
        $visitorIds = [];
        for ($i = 1; $i <= 17; $i++) {
            $uid = 971100 + $i;
            $this->user($uid, sprintf('QA-RS-VISITOR-%02d', $i), self::COUNTRY);
            $visitorIds[] = $uid;
            DB::table('room_visitors')->insert(['room_id' => 972001, 'user_id' => $uid, 'created_at' => '2026-01-01 00:00:0' . ($i % 10), 'updated_at' => '2026-01-01 00:00:00']);
        }
        foreach ([[17, 0], [3, 1], [9, 2]] as [$nth, $pos]) {
            DB::table('room_microphones')->insert(['room_id' => 972001, 'user_id' => 971100 + $nth, 'position' => $pos, 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('room_visitors')->insert(['room_id' => 972002, 'user_id' => 971101, 'created_at' => now(), 'updated_at' => now()]);

        // accounts: a platform admin, a country manager, a region manager that owns country A
        $administrator = $this->adminRoleId('administrator');
        $all = DB::table('admin_permissions')->insertGetId(['name' => 'All QA-RS', 'slug' => '*-qa-rs', 'http_method' => '', 'http_path' => '*', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_permissions')->insert(['role_id' => $administrator, 'permission_id' => $all, 'created_at' => now(), 'updated_at' => now()]);
        $this->accounts['admin'] = $this->account(974001, 'employee', null, $administrator);

        $country = $this->adminRoleId('qa-rs-country', ['name' => 'QA RS country']);
        foreach (['browse-rooms', 'show-rooms', 'create-rooms', 'edit-rooms', 'delete-rooms'] as $slug) {
            $this->permit($country, $slug);
        }
        $this->accounts['country'] = $this->account(974002, 'country', self::COUNTRY, $country);

        $region = $this->adminRoleId('qa-rs-region', ['name' => 'QA RS region']);
        foreach (['browse-rooms', 'show-rooms', 'edit-rooms', 'delete-rooms', 'create-rooms'] as $slug) {
            $this->permit($region, $slug);
        }
        $this->accounts['region'] = $this->account(974003, 'region', self::COUNTRY, $region);
        $regionId = DB::table('regions')->insertGetId(['name' => 'QA-RS-REGION', 'manager_id' => 974003, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('region_countries')->insert(['region_id' => $regionId, 'country_id' => self::COUNTRY, 'created_at' => now(), 'updated_at' => now()]);

        Admin::flushAllCachedPermissions();
    }

    private function permit(int $roleId, string $slug): void
    {
        $permissionId = DB::table('admin_permissions')->where('slug', $slug)->value('id')
            ?? DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_permissions')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $permissionId]);
    }

    private function account(int $id, string $type, ?int $countryId, int $roleId): Admin
    {
        DB::table('admin_users')->insert([
            'id' => $id, 'email' => 'qa-rs-' . $type, 'password' => bcrypt('x'), 'name' => 'QA RS ' . $type, 'type' => $type,
            'country_id' => $countryId, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);

        return Admin::findOrFail($id);
    }

    private function as(string $kind)
    {
        // What Octane does before every request: one page's scripts must not pile onto the next page's.
        \App\Listeners\ResetLaravelAdminStateBeforeOctaneRequest::reset($this->app);
        $this->app['auth']->forgetGuards();
        Cache::flush();
        $this->actingAs($this->accounts[$kind], 'admin');

        return $this;
    }

    private function norm(string $html): string
    {
        $html = preg_replace(
            ['~/storage/avatars/[0-9a-z]+\.\w+~', '/name="_token" value="[^"]+"/','/_token=[A-Za-z0-9]+/', '/grid-row-action-[0-9a-f]+/', '/grid-table[0-9a-f]+/', '/\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(:\d{2}(\.\d+)?)?Z?/', '/\b\d+ (?:second|minute|hour|day|week|month|year)s? ago\b/', '/[0-9a-f]{13,}/', '/csrf-token" content="[^"]+"/', '/\?_pjax=[^"\']*/', "/['\"][A-Za-z0-9]{40}['\"]/"],
            ['/storage/avatars/AVATAR.png', 'name="_token" value="X"','_token=X', 'grid-row-action-X', 'grid-table-X', 'TIME', 'AGO', 'UNIQ', 'csrf-token" content="X"', '', "'TOKEN40'"],
            $html
        );

        $html = preg_replace('/name="numid" value="\d+"/', 'name="numid" value="N"', $html);

        return $html;
    }

    /** @return array<string, mixed> */
    private function page($response): array
    {
        $status = $response->getStatusCode();
        $html = (string) $response->getContent();
        $html = $this->norm($html);
        // the screen is what sits inside the content wrapper: the header, the sidebar (the admin's menu changes with every menu row a suite
        // or a migration leaves behind) and the scripts around it belong to the panel and are not what this test pins
        $at = strpos($html, 'id="pjax-container"');
        if ($at !== false) {
            $html = substr($html, $at);
        }
        preg_match_all('/QA-RS-[A-Z0-9-]+/', $html, $names);
        $text = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags(preg_replace('~<(script|style)\b.*?</\1>~is', '', $html)))));

        return [
            'status' => $status,
            'location' => $response->headers->get('Location') ? preg_replace('#^https?://[^/]+#', '', $response->headers->get('Location')) : null,
            'names_in_order' => array_values(array_unique($names[0])),
            'exception_panel' => str_contains($html, 'exception') && str_contains($html, 'Stack trace'),
            'text' => $text,
        ];
    }

    /** @return array<string, mixed> */
    private function screen(string $screen): array
    {
        [$prefix, $kind] = self::SCREENS[$screen];
        $out = [];

        foreach (self::FILTERS as $filter) {
            $out['grid_' . $filter] = $this->page($this->as($kind)->get($prefix . '?filter=' . $filter));
        }
        $out['grid_search_name'] = $this->page($this->as($kind)->get($prefix . '?room_name=QA-RS-LIVE-TOP'));
        $out['grid_sorted_id'] = $this->page($this->as($kind)->get($prefix . '?_sort[column]=id&_sort[type]=desc'));

        $show = fn (string $label, string $query = '') => $this->page($this->as($kind)->get($prefix . '/' . $this->rooms[$label] . $query));
        // the admin /rooms show wants ?tab= and redirects without it
        $out['show_own_no_tab'] = $show('LIVE-TOP');
        foreach (['admins', 'gifts', 'visitors', 'blacklist', 'info'] as $tab) {
            $out['show_own_tab_' . $tab] = $show('LIVE-TOP', '?tab=' . $tab);
        }
        $out['show_own_visitors_page_2'] = $show('LIVE-TOP', '?tab=visitors&page=2');
        $out['show_own_small'] = $show('LIVE-TOPROOM', '?tab=admins');
        $out['show_not_live'] = $show('NOT-LIVE', '?tab=admins');
        $out['show_foreign'] = $show('FOREIGN-LIVE', '?tab=admins');
        $out['show_missing'] = $this->page($this->as($kind)->get($prefix . '/979999?tab=admins'));

        $out['edit_own'] = $this->page($this->as($kind)->get($prefix . '/' . $this->rooms['LIVE-TOP'] . '/edit'));
        $out['edit_foreign'] = $this->page($this->as($kind)->get($prefix . '/' . $this->rooms['FOREIGN-LIVE'] . '/edit'));
        $out['create'] = $this->page($this->as($kind)->get($prefix . '/create'));

        // writes: what the screen answers and what is left in the table
        $row = fn (string $label) => (array) DB::table('rooms')->where('id', $this->rooms[$label])->first(['room_name', 'room_status', 'pin', 'max_admin', 'sort_num', 'is_top', 'room_description']);
        $slot = array_search($screen, array_keys(self::SCREENS), true);
        $own = 'OWN-' . chr(65 + $slot);
        $foreign = 'FOREIGN-' . chr(65 + $slot);

        $update = ['room_name' => 'QA-RS-RENAMED', 'max_admin' => 6, 'sort_num' => 3, 'room_status' => 'on', 'pin' => 'off', 'is_top' => 'off', '_method' => 'PUT'];
        foreach ([$own, $foreign] as $label) {
            $response = $this->as($kind)->put($prefix . '/' . $this->rooms[$label], $update);
            $out['update_' . (str_starts_with($label, 'OWN') ? 'own' : 'foreign')] = ['status' => $response->getStatusCode(), 'row' => $row($label)];
        }

        $before = DB::table('rooms')->count();
        $response = $this->as($kind)->post($prefix, ['numid' => '77' . $slot, 'room_name' => 'QA-RS-CREATED-' . $slot, 'uid' => 971003, 'max_admin' => 5, 'sort_num' => 1]);
        $out['store'] = ['status' => $response->getStatusCode(), 'rooms_added' => DB::table('rooms')->count() - $before, 'created' => DB::table('rooms')->where('room_name', 'QA-RS-CREATED-' . $slot)->exists()];

        foreach ([$foreign, $own] as $label) {
            $response = $this->as($kind)->delete($prefix . '/' . $this->rooms[$label]);
            $out['destroy_' . (str_starts_with($label, 'OWN') ? 'own' : 'foreign')] = ['status' => $response->getStatusCode(), 'still_there' => DB::table('rooms')->where('id', $this->rooms[$label])->exists()];
        }

        $batch = $this->as($kind)->delete($prefix . '/' . $this->rooms['OWN-G'] . ',' . $this->rooms['FOREIGN-G']);
        $out['destroy_batch_with_foreign'] = ['status' => $batch->getStatusCode(), 'foreign_still_there' => DB::table('rooms')->where('id', $this->rooms['FOREIGN-G'])->exists()];

        return $out;
    }

    public static function screens(): array
    {
        return array_combine(array_keys(self::SCREENS), array_map(fn ($s) => [$s], array_keys(self::SCREENS)));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('screens')]
    public function test_the_screen_renders_and_writes_as_it_did(string $screen): void
    {
        $now = $this->screen($screen);

        if (getenv('ROOM_SCREENS_WRITE') === '1') {
            // Rewritten by hand, on purpose, with a reason in the commit - never by a pipeline, where a red run could be turned green.
            $this->assertEmpty(getenv('CI'), 'ROOM_SCREENS_WRITE must not be set in CI');
            $this->assertEmpty(getenv('GITHUB_ACTIONS'), 'ROOM_SCREENS_WRITE must not be set in CI');
            $fixture = is_file(self::FIXTURE) ? (json_decode((string) file_get_contents(self::FIXTURE), true) ?: []) : [];
            $fixture[$screen] = $now;
            file_put_contents(self::FIXTURE, json_encode($fixture, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n");
            $this->assertTrue(true);

            return;
        }

        $expected = json_decode((string) file_get_contents(self::FIXTURE), true);
        $this->assertIsArray($expected, 'Modules/VoiceRooms/Tests/Fixtures/room-screens.json is missing');

        foreach ($now as $case => $observed) {
            $this->assertSame($expected[$screen][$case] ?? null, $observed, "{$screen}: {$case}");
        }
        $this->assertSame(array_keys($expected[$screen]), array_keys($now));
    }

    public function test_the_fixture_is_not_vacuous(): void
    {
        $f = json_decode((string) file_get_contents(self::FIXTURE), true);
        $this->assertIsArray($f);

        foreach (array_keys(self::SCREENS) as $screen) {
            $seeded = 'QA-RS-LIVE-TOP';
            $grid = $f[$screen]['grid_all'];
            $this->assertSame(200, $grid['status'], "{$screen} grid");
            $this->assertFalse($grid['exception_panel'], "{$screen} grid built");
            $this->assertContains($seeded, $grid['names_in_order'], "{$screen} grid shows the seeded room");

            foreach (['last_create', 'pk', 'party', 'close_room', 'hide_room', 'top_gift', 'trend'] as $filter) {
                $rows = array_filter($f[$screen]['grid_' . $filter]['names_in_order'], fn ($n) => ! str_starts_with($n, 'QA-RS-COUNTRY') && ! str_contains($n, 'OWNER') && ! str_contains($n, 'VISITOR'));
                $this->assertNotEmpty($rows, "{$screen}: the {$filter} tab lists a room, so its query ran on a row");
            }

            $this->assertSame(200, $f[$screen]['show_own_tab_visitors']['status']);
            $this->assertStringContainsString('QA-RS-VISITOR-17', $f[$screen]['show_own_tab_visitors']['text'], "{$screen}: the microphone holder is on the visitors page");
        }

        // a portal never lists the other country's rooms
        foreach (['region_rooms', 'country_rooms'] as $screen) {
            $this->assertNotContains('QA-RS-FOREIGN-LIVE', $f[$screen]['grid_all']['names_in_order'], $screen);
        }
    }

    // ------------------------------------------------------------------------------------
    // What changed for region and country (and for the admin's live rooms) when the screens
    // moved onto one set of traits. Each is asserted here on its own so the
    // difference is a named decision, not just a changed fixture.
    // ------------------------------------------------------------------------------------

    private function names(string $screen, string $query = ''): array
    {
        [$prefix, $kind] = self::SCREENS[$screen];
        $html = (string) $this->as($kind)->get($prefix . $query)->getContent();
        preg_match_all('/QA-RS-[A-Z0-9-]+/', $html, $found);

        return array_values(array_filter(array_unique($found[0]), fn ($n) => ! preg_match('/COUNTRY|OWNER|VISITOR/', $n)));
    }

    public static function allScreens(): array
    {
        return array_combine(array_keys(self::SCREENS), array_map(fn ($k) => [$k], array_keys(self::SCREENS)));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('allScreens')]
    public function test_rooms_are_ordered_as_the_api_orders_them(string $screen): void
    {
        $names = $this->names($screen, '?per_page=100');
        $s2 = 'QA-RS-AUD-S2';
        $plain = 'QA-RS-OWN-A';
        $hot = 'QA-RS-AUD-HOT';

        // a room with status 2 and a pin used to sink below every ordinary room (status_priority 10);
        // the API only puts status 0 last, so the pin keeps it up
        $this->assertLessThan(array_search($plain, $names, true), array_search($s2, $names, true), "{$screen}: a pinned status-2 room ranks with the pinned ones");
        // equal in everything else, the hotter room comes first
        $this->assertLessThan(array_search($plain, $names, true), array_search($hot, $names, true), "{$screen}: hour_hot breaks the tie");
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('allScreens')]
    public function test_the_microphone_comes_from_room_microphones_on_every_screen(string $screen): void
    {
        [$prefix, $kind] = self::SCREENS[$screen];
        $html = (string) $this->as($kind)->get($prefix . '/' . $this->rooms['LIVE-TOP'] . '?tab=visitors')->getContent();
        $text = preg_replace('/\s+/', ' ', strip_tags($html));

        // positions 1, 2 and 3 are held by visitors 17, 3 and 9 (room_microphones); the legacy
        // rooms.microphone CSV of this room names three other users and is no longer read
        $this->assertMatchesRegularExpression('/QA-RS-VISITOR-17\s*ID: 971117 . UID: 900971117 #1\b/u', $text, "{$screen}: visitor 17 holds microphone 1");
        $this->assertMatchesRegularExpression('/QA-RS-VISITOR-03\s*ID: 971103 . UID: 900971103 #2\b/u', $text, "{$screen}: visitor 3 holds microphone 2");
        $this->assertMatchesRegularExpression('/QA-RS-VISITOR-09\s*ID: 971109 . UID: 900971109 #3\b/u', $text, "{$screen}: visitor 9 holds microphone 3");
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('allScreens')]
    public function test_the_visitors_pages_are_stable_and_complete(string $screen): void
    {
        [$prefix, $kind] = self::SCREENS[$screen];
        $ids = function (int $page) use ($prefix, $kind): array {
            $html = (string) $this->as($kind)->get($prefix . '/' . $this->rooms['LIVE-TOP'] . '?tab=visitors&page=' . $page)->getContent();
            // a visitor row: the card (ID: .. UID: ..) then, in the same row, its mic place or "Not on mic"
            preg_match_all('~ID: (\d+) . UID: \d+</span>(?:(?!</tr>).)*?(?:#\d+|Not on mic)~su', $html, $m);

            return $m[1];
        };

        $first = $ids(1);
        $second = $ids(2);

        $this->assertSame($first, $ids(1), "{$screen}: page 1 is the same on every request");
        $this->assertSame($second, $ids(2), "{$screen}: page 2 is the same on every request");
        $this->assertSame([], array_intersect($first, $second), "{$screen}: no visitor on both pages");
        $this->assertCount(17, array_unique(array_merge($first, $second)), "{$screen}: all seventeen visitors are on one of the two pages");
        // the microphone holders lead, then the rest in the order they joined
        $this->assertSame(['971117', '971103', '971109'], array_slice($first, 0, 3), "{$screen}: holders first, by position");
        $rest = array_slice($first, 3);
        $sorted = $rest;
        sort($sorted);
        $this->assertSame($sorted, $rest, "{$screen}: the others by room_visitors.id");
    }

    public function test_a_room_profile_without_a_tab_goes_to_the_first_tab_on_the_rooms_screens(): void
    {
        foreach (self::SCREENS as $screen => [$prefix, $kind]) {
            $room = $this->rooms['LIVE-TOP'];
            $response = $this->as($kind)->get($prefix . '/' . $room);

            // admin, region and country: the one /rooms profile (region and country had no redirect before)
            $this->assertSame(302, $response->getStatusCode(), $screen);
            $this->assertStringEndsWith($prefix . '/' . $room . '?tab=admins', (string) $response->headers->get('Location'), $screen);
        }
    }

    public function test_the_tenancy_of_each_screen_is_the_same_as_before(): void
    {
        foreach (['region_rooms', 'country_rooms'] as $screen) {
            $names = $this->names($screen);
            $this->assertNotContains('QA-RS-FOREIGN-LIVE', $names, $screen);
            $this->assertNotContains('QA-RS-FOREIGN-CLOSED', $names, $screen);
            $this->assertContains('QA-RS-LIVE-TOP', $names, $screen);
        }
        $this->assertContains('QA-RS-FOREIGN-LIVE', $this->names('admin_rooms'), 'the admin sees every country');
        $this->assertSame(404, $this->as('country')->get('/country/rooms/' . $this->rooms['FOREIGN-LIVE'] . '?tab=admins')->getStatusCode());
    }

    public function test_the_tab_links_carry_the_panel_that_asked_even_with_a_warm_cache(): void
    {
        // The tabs header was cached by filter name alone, so the first panel to open a grid
        // handed its own links to every other one for ten minutes.
        Cache::flush();
        $this->actingAs($this->accounts['admin'], 'admin');
        $this->get('/admin/rooms');
        $this->app['auth']->forgetGuards();
        \App\Listeners\ResetLaravelAdminStateBeforeOctaneRequest::reset($this->app);
        $this->actingAs($this->accounts['country'], 'admin');
        $html = (string) $this->get('/country/rooms')->getContent();

        preg_match_all('~<a href="([^"]+)" class="tab-link">~', $html, $links);
        $this->assertNotEmpty($links[1]);
        foreach ($links[1] as $href) {
            $this->assertStringContainsString('/country/rooms', $href);
            $this->assertStringNotContainsString('/admin/rooms', $href);
        }
    }

    public function test_a_country_has_no_create_or_store_route_for_rooms(): void
    {
        foreach (['/country/rooms'] as $prefix) {
            $this->assertSame(404, $this->as('country')->get($prefix . '/create?tab=admins')->getStatusCode(), "GET {$prefix}/create is no create form: it is a room id that does not exist");
            $this->assertSame(405, $this->as('country')->post($prefix, ['room_name' => 'QA-RS-NOPE', 'uid' => 971003])->getStatusCode(), "POST {$prefix}");
        }
        $this->assertFalse(DB::table('rooms')->where('room_name', 'QA-RS-NOPE')->exists());

        // the other verbs are all still there
        foreach (['index', 'show', 'edit', 'update', 'destroy'] as $verb) {
            $this->assertNotNull(app('router')->getRoutes()->getByAction('Modules\\VoiceRooms\\Admin\\Controllers\\Screens\\Portal\\CountryPortalRoomController@' . $verb), $verb);
        }
    }
}
