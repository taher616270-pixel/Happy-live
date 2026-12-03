<?php

namespace Modules\Live\Tests\Feature\Regression;

use App\Admin\Support\DashboardCardScope;
use App\Admin\Support\PanelSlots;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\VoiceRooms\Services\RoomDashboardCards;
use Tests\Concerns\DetectsAdminExceptionPanel;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * The live-rooms list reads the feature's own streams, and the number on each dashboard tile is the number of streams the list shows after the click
 * (the tile and the filter are one query: Modules\Live\Support\PanelStreams). The territory: a region or a country manager sees only the streams
 * whose owner lives in its countries, and another territory's stream is a 404 on the profile, the form and the delete (a batch is checked id by id).
 */
class LiveStreamsListFiguresAndTerritoryTest extends RegressionTestCase
{
    use \Modules\Live\Tests\Support\OpensTheLiveSwitch;
    use \Modules\Live\Tests\Support\SignsIntoThePanel;
    use DetectsAdminExceptionPanel;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheLiveSwitch();
        foreach (['f_live__streams', 'live_session_viewers', 'f_live__stream_admins', 'f_live__stream_seats', 'countries', 'admin_users', 'admin_roles', 'admin_role_users', 'admin_permissions', 'admin_role_permissions'] as $t) {
            if (! Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in the test DB.");
            }
        }
    }

    private function requirePortals(): void
    {
        if (! \Nwidart\Modules\Facades\Module::has('AdminPositions') || ! \Nwidart\Modules\Facades\Module::isEnabled('AdminPositions')) {
            $this->markTestSkipped('the region and country portals belong to the portals feature (AdminPositions): it is not enabled in this run.');
        }
        foreach (['regions', 'region_countries'] as $t) {
            if (! Schema::hasTable($t)) {
                $this->markTestSkipped("the region and country portals need the portals feature: table `{$t}` is missing.");
            }
        }
    }

    /** the streams of one country: on air with viewers, on air without, off air; the ids by name */
    private function aCountryOfStreams(): array
    {
        $country = $this->insertCountry();

        return [
            'country' => $country,
            'watched' => $this->seedStream($country, true, 2)['id'],
            'quiet' => $this->seedStream($country, true, 0)['id'],
            'off' => $this->seedStream($country, false, 0)['id'],
        ];
    }

    /** the streams of $ids the list shows when it is asked with $query (the page, 30 to a page) */
    private function shownBy(string $path, array $query, array $ids): array
    {
        $response = $this->get($path . '?' . http_build_query($query));
        $this->assertSame(200, $response->getStatusCode(), $path . ' returned ' . $response->getStatusCode());
        $this->assertNoAdminExceptionPanel($response, $path);
        $body = (string) $response->getContent();

        return array_values(array_filter($ids, fn ($id) => str_contains($body, $path . '/' . $id . '"')));
    }

    /** the figure a tile of the rooms' stats card shows for the streams of one country */
    private function tile(string $key, int $country): int
    {
        $scope = new DashboardCardScope(fn ($query, $column = null) => $query->where($column ?? 'country_id', $country), 'admin');

        return (int) RoomDashboardCards::roomStats(Request::create('/'), $scope)->getData(true)[$key];
    }

    /** @return array<string, array{0: string, 1: list<string>}> tile => [its href query, the streams it counts] */
    public static function tiles(): array
    {
        return [
            'live: with viewers now' => ['live', ['watched']],
            'active: on air' => ['active', ['watched', 'quiet']],
            'inactive: off air' => ['inactive', ['off']],
        ];
    }

    /** @dataProvider tiles */
    public function test_the_number_on_a_tile_is_the_number_of_streams_the_list_shows_after_the_click(string $key, array $expected): void
    {
        $data = $this->aCountryOfStreams();
        $this->loginAsPlatformAdmin();

        $href = PanelSlots::get('dashboard.room_stat', $key)['href'] ?? null;
        $this->assertNotNull($href, "the tile {$key} has a link");
        $this->assertStringStartsWith('live-rooms?', $href);
        parse_str((string) parse_url($href, PHP_URL_QUERY), $filter);

        $ids = [$data['watched'], $data['quiet'], $data['off']];
        $shown = $this->shownBy('/admin/live-rooms', $filter + ['country' => $data['country']], $ids);

        $this->assertEqualsCanonicalizing(array_map(fn ($name) => $data[$name], $expected), $shown, "the list opened from the {$key} tile shows the streams it counts");
        $this->assertSame(count($shown), $this->tile($key, $data['country']), "the tile {$key} shows the number of rows of the list");
    }

    public function test_a_filter_the_list_ignores_would_show_every_stream_so_the_tiles_filters_are_real(): void
    {
        $data = $this->aCountryOfStreams();
        $this->loginAsPlatformAdmin();
        $ids = [$data['watched'], $data['quiet'], $data['off']];

        $this->assertCount(3, $this->shownBy('/admin/live-rooms', ['country' => $data['country']], $ids), 'with no filter every stream of the country shows');
        $this->assertCount(1, $this->shownBy('/admin/live-rooms', ['country' => $data['country'], 'online' => 1], $ids));
        $this->assertCount(1, $this->shownBy('/admin/live-rooms', ['country' => $data['country'], 'is_live' => 0], $ids));
    }

    public function test_a_region_sees_the_streams_of_its_countries_and_not_another_regions(): void
    {
        $this->requirePortals();
        $mine = $this->aCountryOfStreams();
        $foreign = $this->aCountryOfStreams();
        $this->loginAsScopedPortalManager('region', ['browse-rooms', 'show-rooms'], $mine['country']);

        $ids = [$mine['watched'], $mine['quiet'], $mine['off'], $foreign['watched'], $foreign['quiet'], $foreign['off']];

        $this->assertEqualsCanonicalizing(
            [$mine['watched'], $mine['quiet'], $mine['off']],
            $this->shownBy('/region/live-rooms', [], $ids),
            'a region sees its own countries streams and none of another region'
        );
        $this->assertSame(200, $this->get('/region/live-rooms/' . $mine['watched'])->getStatusCode());
        $this->assertSame(404, $this->get('/region/live-rooms/' . $foreign['watched'])->getStatusCode(), 'the profile of another region stream is a 404');
    }

    public function test_a_country_cannot_open_edit_or_delete_another_countrys_stream_and_a_batch_is_checked_id_by_id(): void
    {
        $this->requirePortals();
        $mine = $this->aCountryOfStreams();
        $foreign = $this->aCountryOfStreams();
        $this->loginAsScopedPortalManager('country', ['browse-live-rooms', 'show-live-rooms', 'edit-live-rooms', 'delete-live-rooms'], $mine['country']);

        $this->assertSame(404, $this->get('/country/live-rooms/' . $foreign['quiet'])->getStatusCode(), 'show');
        $this->assertSame(404, $this->get('/country/live-rooms/' . $foreign['quiet'] . '/edit')->getStatusCode(), 'edit');
        $this->assertSame(404, $this->put('/country/live-rooms/' . $foreign['quiet'], ['title' => 'taken'])->getStatusCode(), 'update');
        $this->assertSame(404, $this->delete('/country/live-rooms/' . $foreign['quiet'])->getStatusCode(), 'delete');
        $this->assertSame(404, $this->delete('/country/live-rooms/' . $mine['quiet'] . ',' . $foreign['quiet'])->getStatusCode(), 'a batch with one foreign id');

        $this->assertSame(2, DB::table('f_live__streams')->whereIn('id', [$mine['quiet'], $foreign['quiet']])->count(), 'nothing was deleted, not even the stream of its own in the batch');
        $this->assertNotSame('taken', DB::table('f_live__streams')->where('id', $foreign['quiet'])->value('title'));

        $this->delete('/country/live-rooms/' . $mine['quiet']);
        $this->assertSame(0, DB::table('f_live__streams')->where('id', $mine['quiet'])->count(), 'its own stream is deleted');
        $this->assertSame(1, DB::table('f_live__streams')->where('id', $foreign['quiet'])->count());
    }

    public function test_the_admin_creates_edits_and_deletes_a_stream_from_the_form_of_the_feature(): void
    {
        $country = $this->insertCountry();
        $owner = $this->seedStream($country)['owner'];
        $ownerId = (int) DB::table('f_live__streams')->orderByDesc('id')->value('owner_id');
        $this->loginAsPlatformAdmin();

        foreach (['/admin/live-rooms/create'] as $path) {
            $response = $this->get($path);
            $this->assertSame(200, $response->getStatusCode(), $path);
            $this->assertNoAdminExceptionPanel($response, $path);
        }

        $title = 'QACREATED' . uniqid();
        $this->post('/admin/live-rooms', ['owner_id' => $this->makeUser()->id, 'title' => $title, 'intro' => 'about it', 'status' => 'on']);
        $created = DB::table('f_live__streams')->where('title', $title)->first();
        $this->assertNotNull($created, 'the stream is saved in the feature table');
        $this->assertNotSame('', (string) $created->numid, 'it gets its own number');

        $edit = $this->get('/admin/live-rooms/' . $created->id . '/edit');
        $this->assertSame(200, $edit->getStatusCode());
        $this->assertNoAdminExceptionPanel($edit, 'edit');
        $this->assertStringContainsString($title, (string) $edit->getContent());

        $this->put('/admin/live-rooms/' . $created->id, ['title' => $title . 'X']);
        $this->assertSame($title . 'X', DB::table('f_live__streams')->where('id', $created->id)->value('title'));

        $this->delete('/admin/live-rooms/' . $created->id);
        $this->assertSame(0, DB::table('f_live__streams')->where('id', $created->id)->count());
        $this->assertSame(0, DB::table('rooms')->where('room_name', $title)->count(), 'nothing went to the rooms table');
    }

    public function test_the_profile_and_the_form_take_one_whole_stream_number_and_nothing_else(): void
    {
        $country = $this->insertCountry();
        $a = $this->seedStream($country)['id'];
        $b = $this->seedStream($country)['id'];
        $this->loginAsPlatformAdmin();

        $this->assertSame(200, $this->get('/admin/live-rooms/' . $a)->getStatusCode());
        foreach (['/admin/live-rooms/' . $a . ',' . $b, '/admin/live-rooms/' . $a . 'abc', '/admin/live-rooms/0', '/admin/live-rooms/' . $a . ',' . $b . '/edit', '/admin/live-rooms/' . $a . 'abc/edit'] as $path) {
            $this->assertSame(404, $this->get($path)->getStatusCode(), $path . ' is not a stream');
        }
        $this->assertSame(404, $this->put('/admin/live-rooms/' . $a . ',' . $b, ['title' => 'both'])->getStatusCode(), 'a batch is for the delete only');
        $this->assertNotSame('both', DB::table('f_live__streams')->whereIn('id', [$a, $b])->value('title'));
    }

    public function test_the_owner_links_to_the_users_page_of_the_panel_that_shows_the_list(): void
    {
        $this->requirePortals();
        $country = $this->insertCountry();
        $stream = $this->seedStream($country, true, 1);
        $ownerId = (int) DB::table('f_live__streams')->where('id', $stream['id'])->value('owner_id');

        $this->loginAsPlatformAdmin();
        $admin = (string) $this->get('/admin/live-rooms?country=' . $country)->getContent() . (string) $this->get('/admin/live-rooms/' . $stream['id'])->getContent();
        $this->assertStringContainsString('/admin/users/' . $ownerId, $admin);

        $this->loginAsScopedPortalManager('country', ['browse-live-rooms', 'show-live-rooms'], $country);
        $portal = (string) $this->get('/country/live-rooms')->getContent() . (string) $this->get('/country/live-rooms/' . $stream['id'])->getContent();
        $this->assertStringContainsString('/country/users/' . $ownerId, $portal, 'the country opens its own user page');
        $this->assertStringNotContainsString('/admin/users/' . $ownerId, $portal, 'and never the admin one');
    }

    public function test_a_panel_without_a_users_page_shows_the_owner_without_a_link(): void
    {
        $panel = new class extends \Modules\Live\Admin\Controllers\Screens\PortalLiveStreamsController {
            public $permission_name = 'live-rooms';

            protected string $portalKey = 'zz_no_such_panel';

            public function link(int $id): ?string
            {
                return $this->userUrl($id);
            }
        };

        $this->assertNull($panel->link(5));
    }

    public function test_the_profile_of_a_stream_shows_its_people_and_links_nowhere_outside_the_feature(): void
    {
        $country = $this->insertCountry();
        $stream = $this->seedStream($country, true, 2, ['session' => 1234]);
        $admin = $this->makeUser(['name' => 'QALRADMINUSER' . uniqid()]);
        $sitter = $this->makeUser(['name' => 'QALRSEATUSER' . uniqid()]);
        DB::table('f_live__stream_admins')->insert(['stream_id' => $stream['id'], 'user_id' => $admin->id, 'assigned_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('f_live__stream_seats')->insert(['stream_id' => $stream['id'], 'position' => 1, 'user_id' => $sitter->id, 'status' => '0', 'created_at' => now(), 'updated_at' => now()]);
        $this->loginAsPlatformAdmin();

        $response = $this->get('/admin/live-rooms/' . $stream['id']);
        $body = (string) $response->getContent();

        $this->assertSame(200, $response->getStatusCode());
        $this->assertNoAdminExceptionPanel($response, '/admin/live-rooms/' . $stream['id']);
        foreach ([$stream['title'], $stream['owner'], $admin->name, $sitter->name, '1,234'] as $text) {
            $this->assertStringContainsString($text, $body);
        }
        $this->assertStringNotContainsString('/admin/rooms/', $body, 'no link to the rooms screens (a stream is not a room)');
        $this->assertStringNotContainsString('rooms/basic', $body);
    }
}
