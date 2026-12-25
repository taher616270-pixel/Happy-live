<?php

namespace Modules\VoiceRooms\Tests\Feature\VoiceRooms;

use App\Admin\Controllers\Concerns\CachesDashboardEndpoints;
use App\Admin\Support\DashboardCardScope;
use App\Admin\Support\PanelSlots;
use Modules\VoiceRooms\Contracts\HostingHours;
use Illuminate\Support\Facades\Cache;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Modules\VoiceRooms\Providers\VoiceRoomsServiceProvider;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Clean separation: the rooms cards of the dashboards (rooms activity, distribution, room stats, most gifted rooms) are
 * registered as 'dashboard.card' slots by the voice rooms provider. A dashboard without the voice rooms has no such card and its URL
 * answers 404; the base no longer reads `rooms` for them.
 */
#[Group('needs:Gifts')]
class RoomDashboardCardsTest extends TestCase
{
    use \Modules\VoiceRooms\Tests\Support\RequiresFeatures;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireFeatures('Gifts');
        PanelSlots::flush();
    }

    protected function tearDown(): void
    {
        PanelSlots::flush();
        VoiceRoomsServiceProvider::registerDashboardCards();
        parent::tearDown();
    }

    private function host(string $portal, bool $sees = true): object
    {
        return new class($portal, $sees) extends Controller {
            use CachesDashboardEndpoints;

            public function __construct(private string $portalName, private bool $sees)
            {
            }

            protected function dashboardPortal(): string
            {
                return $this->portalName;
            }

            protected function dashboardScopeBase(): array
            {
                return [[$this->sees ? 1 : 2]]; // the cache key of what the account may see
            }

            protected function constrainAreaScope($query, ?string $column = null)
            {
                return $this->sees ? $query : $query->where($column ?? 'country_id', -1);
            }

            public function routes(): array
            {
                return $this->dashboardBundleRoutes();
            }

            protected function authorizeDashboardAction(string $method): void
            {
            }
        };
    }

    private function aRoom(string $type, bool $visited, int $isLive = 0): void
    {
        $country = DB::table('countries')->value('id') ?? DB::table('countries')->insertGetId(['name' => 'QA', 'created_at' => now(), 'updated_at' => now()]);
        $owner = DB::table('users')->insertGetId(['name' => 'owner ' . uniqid(), 'email' => uniqid() . '@example.test', 'password' => 'x', 'country_id' => $country]);
        $room = DB::table('rooms')->insertGetId([
            'uid' => $owner, 'mode' => 1, 'type' => $type, 'is_live' => $isLive, 'numid' => random_int(1000000, 9000000), 'room_name' => 'QA',
            'room_status' => 1, 'muted_users' => '', 'created_at' => now(), 'updated_at' => now(),
        ]);
        if ($visited) {
            DB::table('room_visitors')->insert(['room_id' => $room, 'user_id' => $owner, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function test_the_provider_registers_the_four_cards_with_their_urls(): void
    {
        VoiceRoomsServiceProvider::registerDashboardCards();
        $routes = $this->host('admin')->routes();

        foreach (['statistics/rooms-activity' => 'roomsActivity', 'statistics/distribution-rooms' => 'distributionRooms',
            'statistics/room-stats' => 'roomStats', 'statistics/top-room-gifts' => 'topRoomGifts', 'statistics/active-rooms' => 'averageActiveRooms'] as $uri => $action) {
            $this->assertSame($action, $routes[$uri] ?? null, $uri);
        }
    }

    public function test_without_the_voice_rooms_the_cards_do_not_exist_and_answer_404(): void
    {
        $host = $this->host('admin');
        $this->assertArrayNotHasKey('statistics/room-stats', $host->routes());

        foreach (['roomStats', 'topRoomGifts', 'roomsActivity', 'distributionRooms', 'averageActiveRooms'] as $action) {
            try {
                $host->callAction($action, [Request::create('/')]);
                $this->fail("{$action} answered without the voice rooms");
            } catch (NotFoundHttpException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    private function roomCreatedAt(string $at): void
    {
        $country = DB::table('countries')->value('id') ?? DB::table('countries')->insertGetId(['name' => 'QA', 'created_at' => now(), 'updated_at' => now()]);
        $owner = DB::table('users')->insertGetId(['name' => 'owner ' . uniqid(), 'email' => uniqid() . '@example.test', 'password' => 'x', 'country_id' => $country]);
        DB::table('rooms')->insert([
            'uid' => $owner, 'mode' => 1, 'type' => 'audio', 'is_live' => 0, 'numid' => random_int(1000000, 9000000), 'room_name' => 'QA',
            'room_status' => 1, 'muted_users' => '', 'created_at' => $at, 'updated_at' => $at,
        ]);
    }

    /** @return array<string, int> the new rooms of each of the last four weeks, by the label the card gives the week */
    private function newRoomsByWeek(): array
    {
        Cache::flush(); // the card answers are cached for 120 s: the second read would be the first read
        VoiceRoomsServiceProvider::registerDashboardCards();
        $json = $this->host('admin')->callAction('roomsActivity', [Request::create('/', 'GET', ['period' => 'week'])])->getData(true);

        return array_combine($json['labels'], $json['newRooms']);
    }

    public function test_the_weekly_rooms_activity_card_counts_the_week_from_sunday_to_saturday(): void
    {
        Carbon::setTestNow('2026-12-02 12:00:00'); // a Wednesday, in the week that began on Sunday 11-29
        try {
            $before = $this->newRoomsByWeek();
            $this->assertSame(['2026-W45', '2026-W46', '2026-W47', '2026-W48'], array_keys($before), 'the labels are the Sunday weeks');

            $this->roomCreatedAt('2026-11-28 12:00:00'); // Saturday: the last day of the week that began on Sunday 11-22
            $this->roomCreatedAt('2026-11-29 12:00:00'); // Sunday: the first day of the next week
            $this->roomCreatedAt('2026-11-22 08:00:00'); // Sunday: the first day of the week before
            $after = $this->newRoomsByWeek();

            $this->assertSame(2, $after['2026-W47'] - $before['2026-W47'], 'Sunday 11-22 and Saturday 11-28 are one week');
            $this->assertSame(1, $after['2026-W48'] - $before['2026-W48'], 'Sunday 11-29 opens a new week, it is not the last day of the old one');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_room_stats_counts_the_rooms_of_the_scope_and_no_other(): void
    {
        VoiceRoomsServiceProvider::registerDashboardCards();
        $this->aRoom('audio', true);
        $this->aRoom('live', true, 1);

        $all = $this->host('country', true)->callAction('roomStats', [Request::create('/')])->getData(true);
        $none = $this->host('country', false)->callAction('roomStats', [Request::create('/')])->getData(true);

        // the rooms are audio rooms only since the live split (3395647049): the card answers the audio count and nothing else
        $this->assertGreaterThanOrEqual(1, $all['audio']);
        $this->assertSame(['audio'], array_keys($all));
        $this->assertSame(['audio' => 0], $none, 'a scope that sees no country counts no room');
    }

    public function test_top_room_gifts_sums_the_ledger_of_each_room_owner_and_orders_by_it(): void
    {
        VoiceRoomsServiceProvider::registerDashboardCards();
        // the test base empties the model extensions: the rooms' own relation to the gift ledger is put back as the provider boots it
        VoiceRoomsServiceProvider::registerGiftRelations();
        \App\Support\ModelExtensions::apply('room', \Modules\VoiceRooms\Entities\Room::class);
        $small = $this->aRoomWithGifts([5.0]);
        $big = $this->aRoomWithGifts([40.0, 10.0]);
        $this->aRoomWithGifts([]);

        // the query used to order by gifts_sum_gift_price, a column Laravel never named (gifts_sum_giftprice): 42S22
        $answer = $this->host('admin', true)->callAction('topRoomGifts', [Request::create('/')])->getData(true);

        $this->assertSame([50.0, 5.0], array_map('floatval', $answer['data']), 'the biggest first, the room without a gift left out');
        $this->assertNotSame($small, $big);
    }

    /** @param list<float> $prices the gifts the owner of the room received */
    private function aRoomWithGifts(array $prices): int
    {
        $country = DB::table('countries')->value('id') ?? DB::table('countries')->insertGetId(['name' => 'QA', 'created_at' => now(), 'updated_at' => now()]);
        $owner = DB::table('users')->insertGetId(['name' => 'gift owner ' . uniqid(), 'email' => uniqid() . '@example.test', 'password' => 'x', 'country_id' => $country]);
        $room = DB::table('rooms')->insertGetId([
            'uid' => $owner, 'mode' => 1, 'type' => 'audio', 'is_live' => 0, 'numid' => random_int(1000000, 9000000), 'room_name' => 'QA gifts',
            'room_status' => 1, 'muted_users' => '', 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ($prices as $price) {
            DB::table('gift_logs')->insert([
                'type' => 1, 'giftId' => 1, 'roomowner_id' => $owner, 'giftName' => 'QA', 'giftNum' => 1, 'giftPrice' => $price,
                'sender_id' => $owner, 'receiver_id' => $owner, 'receiver_obtain' => 0, 'roomowner_obtain' => 0, 'room_id' => $room,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return $room;
    }

    public function test_the_rooms_tab_view_renders_from_the_voice_rooms_with_its_own_endpoints(): void
    {
        $html = view('voice_rooms::dashboard.rooms_tab', ['statsBase' => 'admin'])->render();

        foreach (['statistics/room-stats', 'statistics/rooms-activity', 'statistics/distribution-rooms'] as $url) {
            $this->assertStringContainsString($url, $html, $url);
        }
        $this->assertStringContainsString('dashboardTabInit.rooms', $html);
    }

    public function test_the_owners_who_went_live_come_from_the_live_port_and_are_zero_without_it(): void
    {
        VoiceRoomsServiceProvider::registerDashboardCards();
        $this->aRoom('audio', false);
        $request = fn () => Request::create('/', 'GET', ['period' => 'day']);

        $this->app->bind(HostingHours::class, fn () => \Mockery::mock(HostingHours::class)->shouldReceive('activeOwnersByPeriod')->andReturn([])->getMock());
        $without = $this->host('admin')->callAction('roomsActivity', [$request()])->getData(true);

        Cache::flush();
        $this->app->bind(HostingHours::class, fn () => \Mockery::mock(HostingHours::class)->shouldReceive('activeOwnersByPeriod')->andReturn([now()->format('Y-m-d') => 1])->getMock());
        $with = $this->host('admin')->callAction('roomsActivity', [$request()])->getData(true);

        $today = array_key_last($with['inactiveRooms']);
        $this->assertSame(now()->format('Y-m-d'), $with['labels'][$today]);
        $this->assertSame($without['inactiveRooms'][$today] - 1, $with['inactiveRooms'][$today], 'one owner live today is one room less inactive today');
    }

    public function test_the_owners_activity_chart_counts_every_room_and_a_country_only_its_own(): void
    {
        VoiceRoomsServiceProvider::registerDashboardCards();
        $this->aRoom('audio', false);

        $owner = $this->host('admin')->callAction('roomsActivity', [Request::create('/', 'GET', ['period' => 'day'])])->getData(true);
        $country = $this->host('country', false)->callAction('roomsActivity', [Request::create('/', 'GET', ['period' => 'day'])])->getData(true);

        $this->assertTrue($owner['success']);
        $this->assertGreaterThanOrEqual(1, array_sum($owner['newRooms']));
        $this->assertSame(0, array_sum($country['newRooms']), 'a country that sees no room has none new');
    }

    public function test_the_longest_sessions_card_answers_labels_and_data_and_honours_the_scope(): void
    {
        VoiceRoomsServiceProvider::registerDashboardCards();
        $this->aRoom('audio', false);

        $all = $this->host('admin', true)->callAction('averageActiveRooms', [Request::create('/')])->getData(true);
        $none = $this->host('admin', false)->callAction('averageActiveRooms', [Request::create('/')])->getData(true);

        $this->assertArrayHasKey('labels', $all);
        $this->assertArrayHasKey('data', $all);
        $this->assertSame([], $none['labels'], 'a scope that sees no country lists no host');
    }

    public function test_the_rooms_statistics_reach_a_country_and_a_region_and_the_gifted_rooms_money_card_stays_the_admins(): void
    {
        VoiceRoomsServiceProvider::registerDashboardCards();

        foreach (['country', 'region'] as $portal) {
            $routes = $this->host($portal)->routes();
            foreach (['roomsActivity', 'distributionRooms', 'roomStats', 'averageActiveRooms', 'peakHours'] as $action) {
                $this->assertContains($action, $routes, "{$portal} sees {$action}");
            }
            $this->assertNotContains('topRoomGifts', $routes, "{$portal} never sees the gifted rooms (it adds up gift prices)");
        }
        $this->assertContains('topRoomGifts', $this->host('admin')->routes());
    }

    public function test_a_region_or_country_sees_only_the_rooms_of_its_own_scope(): void
    {
        VoiceRoomsServiceProvider::registerDashboardCards();
        $this->aRoom('audio', true);

        foreach (['country', 'region'] as $portal) {
            $mine = $this->host($portal, true)->callAction('roomStats', [Request::create('/')])->getData(true);
            $other = $this->host($portal, false)->callAction('roomStats', [Request::create('/')])->getData(true);

            $this->assertGreaterThanOrEqual(1, $mine['audio'], "{$portal} counts the rooms of its countries");
            $this->assertSame(['audio' => 0], $other, "{$portal} outside its scope counts none");
        }
    }

    public function test_a_row_another_feature_registers_is_drawn_in_its_order_between_the_cards_own(): void
    {
        VoiceRoomsServiceProvider::registerDashboardCards();
        $seen = [];
        PanelSlots::register('dashboard.distribution_row', 'zz_fake_live', 'voice_rooms', [
            'label' => 'ZZ Fake Live Rooms',
            'order' => 25,
            'value' => function (DashboardCardScope $scope) use (&$seen) {
                $seen[] = $scope->portal();

                return 7;
            },
        ]);

        $answer = $this->host('country', true)->callAction('distributionRooms', [Request::create('/')])->getData(true);

        $this->assertSame(['Rooms with PK', 'Audio Rooms', 'ZZ Fake Live Rooms', 'Inactive Rooms'], $answer['labels'], 'after Audio (20), before Inactive (30)');
        $this->assertSame(7, $answer['data'][2]);
        $this->assertSame(['country'], $seen, 'the row is handed the scope of the dashboard that asks');
    }

    public function test_a_row_with_no_order_comes_last_and_a_failing_row_is_left_out(): void
    {
        VoiceRoomsServiceProvider::registerDashboardCards();
        PanelSlots::register('dashboard.distribution_row', 'zz_last', 'voice_rooms', ['label' => 'ZZ Last', 'value' => fn () => 3]);
        PanelSlots::register('dashboard.distribution_row', 'zz_broken', 'voice_rooms', ['label' => 'ZZ Broken', 'order' => 5, 'value' => fn () => throw new \RuntimeException('boom')]);
        PanelSlots::register('dashboard.distribution_row', 'zz_bad_shape', 'voice_rooms', ['label' => 'ZZ No Value']);

        $answer = $this->host('admin')->callAction('distributionRooms', [Request::create('/')])->getData(true);

        $this->assertSame(['Rooms with PK', 'Audio Rooms', 'Inactive Rooms', 'ZZ Last'], $answer['labels'], 'the broken and the shapeless rows are not drawn, the numberless one is last');
    }

    public function test_without_a_registered_row_the_card_has_its_three_rows(): void
    {
        VoiceRoomsServiceProvider::registerDashboardCards();

        $answer = $this->host('admin')->callAction('distributionRooms', [Request::create('/')])->getData(true);

        $this->assertSame(['Rooms with PK', 'Audio Rooms', 'Inactive Rooms'], $answer['labels']);
    }

    public function test_room_stats_carries_the_figures_other_features_register_without_replacing_its_own(): void
    {
        VoiceRoomsServiceProvider::registerDashboardCards();
        $seen = [];
        PanelSlots::register('dashboard.room_stat', 'zz_fake_live', 'voice_rooms', [
            'order' => 20,
            'value' => function (DashboardCardScope $scope) use (&$seen) {
                $seen[] = $scope->portal();

                return 5;
            },
        ]);
        PanelSlots::register('dashboard.room_stat', 'zz_early', 'voice_rooms', ['order' => 10, 'value' => fn () => 2]);
        PanelSlots::register('dashboard.room_stat', 'audio', 'voice_rooms', ['value' => fn () => 999]);
        PanelSlots::register('dashboard.room_stat', 'zz_broken', 'voice_rooms', ['value' => fn () => throw new \RuntimeException('boom')]);
        PanelSlots::register('dashboard.room_stat', 'zz_no_value', 'voice_rooms', ['order' => 1]);

        $answer = $this->host('country', true)->callAction('roomStats', [Request::create('/')])->getData(true);

        $this->assertSame(['audio', 'zz_early', 'zz_fake_live'], array_keys($answer), 'own figure first, the others in their order; the broken and the shapeless left out');
        $this->assertNotSame(999, $answer['audio'], 'a registered figure never takes the place of the rooms own');
        $this->assertSame([2, 5], [$answer['zz_early'], $answer['zz_fake_live']]);
        $this->assertSame(['country'], $seen, 'the figure is handed the scope of the dashboard that asks');
    }

    public function test_the_stats_card_draws_a_tile_for_each_registered_figure_in_order(): void
    {
        PanelSlots::register('dashboard.room_stat', 'zz_second', 'voice_rooms', ['order' => 30, 'label' => 'ZZ Second Label', 'icon' => 'fa-solid fa-star', 'href' => 'zz-second?x=1', 'value' => fn () => 1]);
        PanelSlots::register('dashboard.room_stat', 'zz_first', 'voice_rooms', ['order' => 10, 'label' => 'ZZ First Label', 'value' => fn () => 2]);
        PanelSlots::register('dashboard.room_stat', 'zz_unnamed', 'voice_rooms', ['order' => 50, 'value' => fn () => 3]);

        $html = view('voice_rooms::dashboard.room_stats', ['statsBase' => 'admin'])->render();

        $positions = array_map(fn ($needle) => strpos($html, $needle), ['Audio Rooms', 'ZZ First Label', 'ZZ Second Label', 'zz_unnamed']);
        $this->assertNotContains(false, $positions, 'every tile is drawn');
        $sorted = $positions;
        sort($sorted);
        $this->assertSame($sorted, $positions, 'Audio first, then the figures in their order');
        $this->assertStringContainsString('roomStat_zz_second', $html);
        $this->assertStringContainsString('fa-star', $html);
        $this->assertStringContainsString('zz-second?x=1', $html, 'the tile links where its feature says');
        $this->assertStringContainsString('data-room-stat', $html, 'the script fills the tiles from the answer');
    }

    public function test_a_tile_link_is_a_panel_path_only(): void
    {
        foreach (['https://evil.example/x', '//evil.example/x', 'a/../../etc', 'a/b/..', 'zz-page?back=../x', 'javascript:alert(1)', 'JaVaScRiPt:alert(1)', '/etc/passwd', "ok
<script>", 'a b'] as $i => $href) {
            PanelSlots::register('dashboard.room_stat', "zz_bad_{$i}", 'voice_rooms', ['label' => "ZZ Bad {$i}", 'href' => $href, 'value' => fn () => 1]);
        }
        PanelSlots::register('dashboard.room_stat', 'zz_good', 'voice_rooms', ['label' => 'ZZ Good', 'href' => 'zz-good?is_live=1', 'value' => fn () => 1]);

        $html = view('voice_rooms::dashboard.room_stats', ['statsBase' => 'admin'])->render();

        foreach (['evil.example', 'javascript', 'JaVaScRiPt', 'passwd', 'alert(1)', 'a/..', 'back=..'] as $needle) {
            $this->assertStringNotContainsString($needle, $html, "{$needle} never reaches the page");
        }
        $this->assertStringContainsString('zz-good?is_live=1', $html, 'a path inside the panel is linked');
        $this->assertStringContainsString('ZZ Bad 0', $html, 'the tile itself is still drawn, without the link');
    }

    public function test_the_tile_label_is_translated_escaped_and_falls_back_to_the_figures_own_name(): void
    {
        app('translator')->addLines(['zz.labelkey' => 'ZZ Translated Label', '*.zz_unnamed' => 'ZZ Unnamed Translated'], app()->getLocale());
        PanelSlots::register('dashboard.room_stat', 'zz_named', 'voice_rooms', ['order' => 10, 'label' => 'zz.labelkey', 'value' => fn () => 1]);
        PanelSlots::register('dashboard.room_stat', 'zz_unnamed', 'voice_rooms', ['order' => 20, 'value' => fn () => 1]);
        PanelSlots::register('dashboard.room_stat', 'zz_markup', 'voice_rooms', ['order' => 30, 'label' => '<b id="zz-injected">x</b>', 'icon' => 'fa-solid fa-star" onclick="zz()', 'value' => fn () => 1]);

        $html = view('voice_rooms::dashboard.room_stats', ['statsBase' => 'admin'])->render();

        $this->assertStringContainsString('ZZ Translated Label', $html, 'the label is read through the translation');
        $this->assertStringNotContainsString('zz.labelkey', $html);
        $this->assertStringContainsString('ZZ Unnamed Translated', $html, 'no label: the figures own name, read through the translation (no fixed text)');
        $this->assertStringNotContainsString('<b id="zz-injected">', $html, 'the label is escaped');
        $this->assertStringContainsString('&lt;b', $html);
        $this->assertStringNotContainsString('onclick="zz()', $html, 'the icon never leaves its attribute');
    }

    public function test_the_stats_tiles_open_the_page_of_the_portal_the_dashboard_is_in(): void
    {
        PanelSlots::register('dashboard.room_stat', 'zz_linked', 'voice_rooms', ['label' => 'ZZ Linked', 'href' => 'zz-page?x=1', 'value' => fn () => 1]);

        foreach (['admin', 'region', 'country'] as $portal) {
            $html = view('voice_rooms::dashboard.room_stats', ['statsBase' => $portal])->render();

            preg_match_all('/href="([^"]+)"/', $html, $found);
            $this->assertCount(2, $found[1], "{$portal}: the Audio tile and the registered one");
            foreach ($found[1] as $link) {
                $this->assertStringStartsWith(url($portal) . '/', $link, "{$portal}: every link starts with its own portal");
            }
            $this->assertStringContainsString(url($portal . '/rooms?online=1'), html_entity_decode($html), "{$portal}: Audio opens the portal's rooms");
            $this->assertStringContainsString(url($portal . '/zz-page?x=1'), html_entity_decode($html));
        }

        foreach (['evil.example', 'bd', 'live', 'admin/../x'] as $notAllowed) {
            $other = view('voice_rooms::dashboard.room_stats', ['statsBase' => $notAllowed])->render();
            $this->assertStringNotContainsString(url($notAllowed . '/'), $other, "{$notAllowed} is not a panel of the dashboards: no link and no request goes to it");
            $this->assertStringContainsString(url('admin/rooms?online=1'), html_entity_decode($other), "{$notAllowed}: falls back to the admin panel");
        }

        $none = view('voice_rooms::dashboard.room_stats')->render();
        $this->assertStringContainsString(url('admin/rooms?online=1'), html_entity_decode($none), 'no base given: the admin panel, and no undefined variable');
    }

    public function test_every_rooms_card_declares_the_dashboards_that_draw_it(): void
    {
        VoiceRoomsServiceProvider::registerDashboardCards();

        foreach (PanelSlots::all('dashboard.card') as $action => $card) {
            if (! in_array($action, ['roomsActivity', 'distributionRooms', 'roomStats', 'topRoomGifts', 'averageActiveRooms', 'peakHours', 'topUsersData', 'topUsersVisits'], true)) {
                continue;
            }
            $this->assertArrayHasKey('portals', $card, "{$action} says which dashboards draw it");
            $this->assertNotEmpty($card['portals']);
        }
        $this->assertSame(['admin'], PanelSlots::get('dashboard.card', 'topRoomGifts')['portals']);
        $this->assertSame(['admin', 'country', 'region'], PanelSlots::get('dashboard.card', 'roomStats')['portals']);
        $this->assertSame(['admin', 'country', 'region'], PanelSlots::get('dashboard.tab', 'rooms')['portals']);
    }
}
