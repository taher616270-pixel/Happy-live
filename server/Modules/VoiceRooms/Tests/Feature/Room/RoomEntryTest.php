<?php

namespace Modules\VoiceRooms\Tests\Feature\Room;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Modules\VoiceRooms\Entities\Room;
use Modules\VoiceRooms\Domain\Repositories\RoomRepository;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Entering rooms through the API.
 */
class RoomEntryTest extends TestCase
{
    use \Modules\VoiceRooms\Tests\Concerns\BuildsRoomsAndStreams;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Queue::fake();
        Event::fake();
        $this->fakeStreamEngine();
    }

    private function enterWith(User $user, int $roomId, ?string $pass)
    {
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
        Sanctum::actingAs($user);

        return $this->postJson('/api/rooms/enter_room', array_filter(['room_id' => $roomId, 'room_pass' => $pass], fn ($v) => $v !== null));
    }

    public function test_a_locked_room_with_no_password(): void
    {
        $locked = $this->roomOwnedBy(User::factory()->create(), ['room_pass' => '482913']);

        $response = $this->enterWith(User::factory()->create(), $locked, null);

        $this->assertSame(409, $response->getStatusCode());
        $this->assertStringNotContainsString('482913', $response->getContent());
    }

    public function test_a_locked_room_with_a_wrong_password(): void
    {
        $locked = $this->roomOwnedBy(User::factory()->create(), ['room_pass' => '482913']);

        $response = $this->enterWith(User::factory()->create(), $locked, '111111');

        $this->assertSame(410, $response->getStatusCode());
        $this->assertStringNotContainsString('482913', $response->getContent());
    }

    public function test_a_locked_room_with_the_right_password(): void
    {
        $owner = User::factory()->create();
        $locked = $this->roomOwnedBy($owner, ['room_pass' => '482913']);

        $guest = $this->enterWith(User::factory()->create(), $locked, '482913');
        $this->assertSame(200, $guest->getStatusCode());
        $this->assertStringNotContainsString('482913', $guest->getContent());
        $this->assertStringContainsString('"password_status":true', $guest->getContent());

        $own = $this->enterWith($owner, $locked, null);
        $this->assertSame(200, $own->getStatusCode());
        $this->assertStringNotContainsString('482913', $own->getContent());
        $this->assertStringContainsString('"password_status":true', $own->getContent());
    }

    public function test_a_guest_reply(): void
    {
        $owner = User::factory()->create();
        $locked = $this->roomOwnedBy($owner, ['room_pass' => '482913']);

        $this->withoutMiddleware([\App\Http\Middleware\CheckLatestToken::class, \App\Http\Middleware\UpdateLastSeen::class]);
        Sanctum::actingAs(User::factory()->create());
        $response = $this->postJson('/api/rooms/enter_room', ['room_id' => $locked, 'room_pass' => '482913', 'uid' => $owner->id, 'user_id' => $owner->id, 'owner_id' => $owner->id]);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringNotContainsString('482913', $response->getContent());
    }

    public function test_the_count_hook_has_no_route(): void
    {
        $actions = collect(Route::getRoutes()->getRoutes())->map(fn ($r) => (string) ($r->getActionName()))->all();

        foreach ($actions as $action) {
            $this->assertStringNotContainsString('updateRoomCount', $action);
        }
    }

    private function pickingRandomly(User $owner): void
    {
        $repo = \Mockery::mock(RoomRepository::class)->makePartial();
        $repo->shouldReceive('randomOwner')->andReturn($owner->id);
        $this->app->instance(RoomRepository::class, $repo);
    }

    private function enterRandomly(User $user, int $roomId, ?string $pass = null)
    {
        $this->withoutMiddleware([\App\Http\Middleware\CheckLatestToken::class, \App\Http\Middleware\UpdateLastSeen::class]);
        Sanctum::actingAs($user);

        return $this->postJson('/api/rooms/enter_room', array_filter(['room_id' => $roomId, 'room_pass' => $pass, 'sub_type' => 'random'], fn ($v) => $v !== null));
    }

    public function test_a_random_entry_to_a_locked_room(): void
    {
        $person = User::factory()->create();
        $this->roomOwnedBy($person, ['count_room_socket' => 1]);
        $locked = $this->roomOwnedBy(User::factory()->create(), ['room_pass' => '482913', 'is_afk' => 0]);
        $this->pickingRandomly($person);

        $this->assertSame(409, $this->enterRandomly($person, $locked)->getStatusCode());
        $this->assertSame(410, $this->enterRandomly($person, $locked, '111111')->getStatusCode());
        $this->assertEmpty(Room::query()->whereKey($locked)->value('is_afk'));
    }

    public function test_a_random_entry_to_an_open_room_and_the_owner_entry(): void
    {
        $person = User::factory()->create();
        $this->roomOwnedBy($person, ['count_room_socket' => 1]);
        $open = $this->roomOwnedBy(User::factory()->create(), ['room_pass' => '']);
        $this->pickingRandomly($person);

        $this->assertSame(200, $this->enterRandomly($person, $open)->getStatusCode());

        $owner = User::factory()->create();
        $ownLocked = $this->roomOwnedBy($owner, ['room_pass' => '482913']);
        $this->assertSame(200, $this->enterWith($owner, $ownLocked, null)->getStatusCode());
    }
}
