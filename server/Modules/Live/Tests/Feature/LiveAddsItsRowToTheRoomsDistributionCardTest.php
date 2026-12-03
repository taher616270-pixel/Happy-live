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
use Modules\Live\Models\LiveStream;
use Modules\VoiceRooms\Services\RoomDashboardCards;
use Tests\TestCase;

/**
 * The rooms' distribution card of the dashboards has no row for the broadcast (the rooms do not know it): the live feature registers its own
 * 'dashboard.distribution_row', after Audio Rooms, with the number of its streams whose owner the dashboard may see. Without the feature the row is not there.
 */
final class LiveAddsItsRowToTheRoomsDistributionCardTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        // the registrations are the providers' own, made when the application booted: nothing is registered here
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

        return RoomDashboardCards::distributionRooms(Request::create('/'), $scope)->getData(true);
    }

    private function row(array $answer): ?int
    {
        $at = array_search(__('Live Rooms'), $answer['labels'], true);

        return $at === false ? null : $answer['data'][$at];
    }

    public function test_the_live_provider_registers_the_row_for_the_live_feature(): void
    {
        $this->assertSame('live', PanelSlots::ownerOf('dashboard.distribution_row', 'live_rooms'));
        $this->assertSame(25, PanelSlots::get('dashboard.distribution_row', 'live_rooms')['order']);
    }

    public function test_the_row_counts_the_streams_and_sits_after_audio_rooms(): void
    {
        $before = (int) $this->row($this->card());
        $owner = User::factory()->create();
        LiveStream::query()->create(['owner_id' => $owner->id, 'title' => 'a', 'status' => 1, 'is_live' => true]);
        LiveStream::query()->create(['owner_id' => $owner->id, 'title' => 'b', 'status' => 1, 'is_live' => false]);

        $answer = $this->card();

        $this->assertSame($before + 2, $this->row($answer), 'every stream counts, as every live room did');
        $this->assertSame([__('Rooms with PK'), __('Audio Rooms'), __('Live Rooms'), __('Inactive Rooms')], $answer['labels']);
    }

    public function test_the_row_counts_only_the_owners_the_dashboard_may_see(): void
    {
        $mine = User::factory()->create();
        $other = User::factory()->create();
        LiveStream::query()->create(['owner_id' => $mine->id, 'title' => 'a', 'status' => 1, 'is_live' => true]);
        LiveStream::query()->create(['owner_id' => $other->id, 'title' => 'b', 'status' => 1, 'is_live' => true]);

        $answer = $this->card(fn ($query, $column = null) => $query->where($column ?? 'id', $mine->id));

        $this->assertSame(1, $this->row($answer));
    }

    public function test_without_the_feature_the_row_is_not_there(): void
    {
        $owner = User::factory()->create();
        LiveStream::query()->create(['owner_id' => $owner->id, 'title' => 'a', 'status' => 1, 'is_live' => true]);
        $this->setLive(false);

        $answer = $this->card();

        $this->assertNull($this->row($answer));
        $this->assertSame([__('Rooms with PK'), __('Audio Rooms'), __('Inactive Rooms')], $answer['labels']);
    }
}
