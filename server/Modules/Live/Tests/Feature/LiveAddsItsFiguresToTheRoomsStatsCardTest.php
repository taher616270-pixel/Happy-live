<?php

declare(strict_types=1);

namespace Modules\Live\Tests\Feature;

use App\Admin\Support\DashboardCardScope;
use App\Admin\Support\PanelSlots;
use App\Models\AppFeature;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Live\Models\LiveStream;
use Modules\VoiceRooms\Services\RoomDashboardCards;
use Tests\TestCase;

/**
 * The rooms' stats card of the dashboards (statistics/room-stats) answers `audio` itself; the live feature registers `live`, `active` and `inactive`
 * (`dashboard.room_stat`) over its own streams, narrowed to the owners the dashboard may see. `live` is the streams with viewers right now.
 */
final class LiveAddsItsFiguresToTheRoomsStatsCardTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        // the registrations are the provider's own, made when the application booted: nothing is registered here
        $this->setLive(true);
    }

    private function setLive(bool $on): void
    {
        AppFeature::query()->updateOrCreate(['slug' => 'live'], ['status' => $on ? 1 : 0, 'name' => 'live']);
        Cache::forget('app_feature_status_live');
        Cache::flush();
    }

    private function card(?\Closure $constrain = null): array
    {
        $scope = new DashboardCardScope($constrain ?? fn ($query, $column = null) => $query, 'admin');

        return RoomDashboardCards::roomStats(Request::create('/'), $scope)->getData(true);
    }

    private function stream(User $owner, bool $onAir, int $viewers = 0): LiveStream
    {
        $stream = LiveStream::query()->create(['owner_id' => $owner->id, 'title' => 's', 'status' => 1, 'is_live' => $onAir]);
        for ($i = 0; $i < $viewers; $i++) {
            DB::table('live_session_viewers')->insert(['room_id' => $stream->id, 'user_id' => User::factory()->create()->id, 'created_at' => now()]);
        }

        return $stream;
    }

    public function test_the_provider_registers_the_three_figures_for_the_live_feature(): void
    {
        foreach (['live', 'active', 'inactive'] as $key) {
            $this->assertSame('live', PanelSlots::ownerOf('dashboard.room_stat', $key), $key);
        }
    }

    public function test_the_figures_count_the_streams_on_air_off_air_and_with_viewers(): void
    {
        $before = $this->card();
        $owner = User::factory()->create();
        $this->stream($owner, true, 2);
        $this->stream($owner, true);
        $this->stream($owner, false);

        $answer = $this->card();

        $this->assertSame($before['active'] + 2, $answer['active']);
        $this->assertSame($before['inactive'] + 1, $answer['inactive']);
        $this->assertSame($before['live'] + 1, $answer['live'], 'one stream has viewers (two viewers of it count once)');
        $this->assertSame($before['audio'], $answer['audio'], 'the rooms own figure is not touched');
    }

    public function test_the_figures_count_only_the_owners_the_dashboard_may_see(): void
    {
        $mine = User::factory()->create();
        $other = User::factory()->create();
        $this->stream($mine, true, 1);
        $this->stream($other, true, 1);
        $this->stream($other, false);

        $answer = $this->card(fn ($query, $column = null) => $query->where($column ?? 'id', $mine->id));

        $this->assertSame(['audio', 'live', 'active', 'inactive'], array_keys($answer), 'same keys, same order as the old answer');
        $this->assertSame([1, 1, 0], [$answer['active'], $answer['live'], $answer['inactive']]);
    }

    public function test_the_card_draws_a_tile_for_each_figure_in_order_with_its_own_icon_and_link(): void
    {
        $html = view('voice_rooms::dashboard.room_stats', ['statsBase' => 'admin'])->render();

        $at = [];
        foreach (['Audio Rooms', 'Live Rooms (With viewers)', 'Live Stream (On air)', 'Live Stream (Off air)'] as $label) {
            $at[$label] = strpos($html, '>' . e(__($label)) . '<');
            $this->assertNotFalse($at[$label], $label . ' has a tile');
        }
        $this->assertSame(array_values($at), collect($at)->sort()->values()->all(), 'audio, live, active, inactive');
        foreach (['roomStat_live', 'roomStat_active', 'roomStat_inactive'] as $id) {
            $this->assertStringContainsString('id="' . $id . '"', $html);
        }
        $this->assertSame(2, substr_count($html, 'fa-microphone') - substr_count($html, 'fa-microphone-slash'), 'the live and the active tiles: the microphone');
        $this->assertSame(1, substr_count($html, 'fa-microphone-slash'), 'the inactive tile: the microphone with a slash');
        foreach (['live-rooms?online=1', 'live-rooms?is_live=1', 'live-rooms?is_live=0'] as $link) {
            $this->assertStringContainsString($link, $html, 'the tile opens the list with the filter that shows the streams it counts');
        }
    }

    public function test_without_the_feature_the_card_has_the_rooms_figure_only(): void
    {
        $this->stream(User::factory()->create(), true, 1);
        $this->setLive(false);

        $answer = $this->card();

        $this->assertSame(['audio'], array_keys($answer));
    }
}
