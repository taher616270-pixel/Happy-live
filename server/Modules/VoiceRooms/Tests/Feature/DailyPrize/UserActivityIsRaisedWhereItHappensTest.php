<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Tests\Feature\DailyPrize;

use App\Events\Users\UserActivity;
use App\Jobs\ConvertImageToWebPJob;
use Modules\VoiceRooms\Entities\LiveTime;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * The four places the app raises base.user_activity: once after a success, never after a refusal.
 * (A profile upload raises it per image, amount 1 each.)
 */
#[Group('needs:DailyPrize')]
#[Group('needs:Events')]
final class UserActivityIsRaisedWhereItHappensTest extends TestCase
{
    use \Modules\VoiceRooms\Tests\Support\RequiresFeatures;
    use AppliesPanelBans;
    use \Modules\VoiceRooms\Tests\Concerns\BuildsRoomsAndStreams;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireFeatures('DailyPrize', 'Events');
        Cache::flush();
        Queue::fake();
        $this->fakeStreamEngine();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
        Event::fake([UserActivity::class]);
    }

    private function raised(string $kind, ?int $user = null, ?string $scope = null): int
    {
        return Event::dispatched(UserActivity::class, fn (UserActivity $e) => $e->kind === $kind
            && ($user === null || $e->userId === $user)
            && ($scope === null || $e->scope === $scope)
            && $e->amount === 1)->count();
    }

    public function test_entering_a_room_raises_it_once(): void
    {
        $user = $this->appUser();
        $roomId = $this->roomOwnedBy($this->appUser());

        $this->enterRoom($user, $roomId)->assertOk();

        $this->assertSame(1, $this->raised('enter_room', $user->id));
    }

    public function test_a_refused_entry_raises_nothing(): void
    {
        $user = $this->appUser();
        $owner = $this->appUser();
        $locked = $this->roomOwnedBy($owner, ['room_pass' => 'secret']);

        $this->assertNotSame(200, $this->enterRoom($user, $locked)->getStatusCode(), 'no password');
        Sanctum::actingAs($user);
        $this->assertNotSame(200, $this->postJson('/api/rooms/enter_room', ['room_id' => $locked, 'room_pass' => 'wrong'])->getStatusCode(), 'wrong password');
        $this->assertNotSame(200, $this->enterRoom($user, 999999999)->getStatusCode(), 'no such room');

        $banned = $this->appUser();
        $this->applyPanelBan($banned, ['duration' => '1w', 'restrictions' => ['enter_rooms']]);
        $open = $this->roomOwnedBy($this->appUser());
        $this->assertNotSame(200, $this->enterRoom($banned, $open)->getStatusCode(), 'banned from rooms');

        Event::assertNotDispatched(UserActivity::class);
    }

    private function aLiveTimer(int $user, int $secondsAgo, ?int $endedAt = null): LiveTime
    {
        return LiveTime::query()->create(['uid' => $user, 'start_time' => now()->timestamp - $secondsAgo, 'end_time' => $endedAt]);
    }

    private function micEvents(): \Illuminate\Support\Collection
    {
        return Event::dispatched(UserActivity::class, fn (UserActivity $e) => $e->kind === 'up_mic');
    }

    public function test_taking_a_mic_seat_raises_nothing_by_itself_the_session_does_when_it_ends(): void
    {
        $owner = User::factory()->create();
        $caller = User::factory()->create();
        $roomId = DB::table('rooms')->insertGetId([
            'uid' => $owner->id, 'mode' => 1, 'type' => 'audio', 'numid' => random_int(1000000, 9000000), 'room_name' => 'QA Room',
            'room_status' => 1, 'muted_users' => '', 'created_at' => now(), 'updated_at' => now(),
        ]);

        Sanctum::actingAs($caller);
        $this->postJson('api/rooms/up-microphone', ['room_id' => $roomId, 'owner_id' => $owner->id, 'position' => 2])->assertOk();

        $this->assertSame(0, $this->micEvents()->count(), 'sitting down is not time on the mic yet');
    }

    public function test_closing_a_live_timer_raises_the_seconds_once_keyed_by_the_session(): void
    {
        $user = User::factory()->create();
        $timer = $this->aLiveTimer($user->id, 300);
        $this->assertSame(0, $this->micEvents()->count(), 'an open timer raises nothing');

        $timer->end_time = time();
        $timer->save();

        $events = $this->micEvents();
        $this->assertSame(1, $events->count());
        $this->assertSame($user->id, $events[0][0]->userId);
        $this->assertEqualsWithDelta(300, $events[0][0]->amount, 3);
        $this->assertSame('live_time:' . $timer->id, $events[0][0]->session);

        $timer->hours = 9;
        $timer->save();
        $this->assertSame(1, $this->micEvents()->count(), 'saving the closed timer again raises nothing');
    }

    public function test_a_timer_with_no_time_or_negative_time_raises_nothing_and_a_row_created_closed_raises_nothing(): void
    {
        $user = User::factory()->create();

        $zero = $this->aLiveTimer($user->id, 0);
        $zero->end_time = $zero->start_time;
        $zero->save();
        $backwards = $this->aLiveTimer($user->id, 0);
        $backwards->end_time = $backwards->start_time - 50;
        $backwards->save();
        $this->assertSame(0, $this->micEvents()->count());

        $this->aLiveTimer($user->id, 600, time());
        $this->assertSame(0, $this->micEvents()->count(), 'a row made already closed is not a session the server saw');
    }

    public function test_the_live_time_endpoint_cannot_manufacture_mic_time(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('api/rooms/liveTime', ['sec' => 3600])->assertOk();

        $this->assertSame(0, $this->micEvents()->count(), 'a caller-sent number of seconds is not time on the mic');
    }

    public function test_every_way_the_session_ends_closes_the_timer_through_the_same_place(): void
    {
        $this->travelTo(now()->startOfDay()->addHours(12));   // a session over midnight is two rows and raises two: at noon the two minutes are one
        $user = User::factory()->create();
        $this->aLiveTimer($user->id, 120);

        \Modules\VoiceRooms\Services\MicDayTimer::calcTime($user->id);

        $events = $this->micEvents();
        $this->assertSame(1, $events->count(), 'calcTime (go mic, kick, leaving the room, a dropped connection) closes it');
        $this->assertEqualsWithDelta(120, $events[0][0]->amount, 5);

        \Modules\VoiceRooms\Services\MicDayTimer::calcTime($user->id);
        $this->assertSame(1, $this->micEvents()->count(), 'a second close finds no open timer');
    }

    public function test_each_uploaded_profile_image_raises_it_and_a_profile_update_without_images_raises_nothing(): void
    {
        Queue::fake([ConvertImageToWebPJob::class]);
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->post('api/profile/update', ['name' => 'no-images'])->assertStatus(200);
        Event::assertNotDispatched(UserActivity::class);

        $this->post('api/profile/update', [
            'name' => 'two-images',
            'new_multi_image' => [UploadedFile::fake()->image('a.jpg', 300, 300), UploadedFile::fake()->image('b.jpg', 300, 300)],
        ])->assertStatus(200);

        $this->assertSame(2, $this->raised('images', $user->id, 'profile'));
    }

    #[Group('needs:RoomPk')]
    public function test_changing_the_room_image_raises_it_for_the_owner_and_not_for_a_stranger(): void
    {
        $this->requireFeatures('RoomPk');
        $owner = $this->appUser();
        $stranger = $this->appUser();
        $this->roomOwnedBy($owner, ['type' => 'live']);

        Sanctum::actingAs($stranger);
        $this->assertNotSame(200, $this->postJson('api/rooms/pk/change-image', ['owner_id' => $owner->id])->getStatusCode());
        Event::assertNotDispatched(UserActivity::class);

        Sanctum::actingAs($owner);
        $this->postJson('api/rooms/pk/change-image', ['owner_id' => $owner->id])->assertOk();
        $this->assertSame(1, $this->raised('images', $owner->id, 'row'));
    }
}
