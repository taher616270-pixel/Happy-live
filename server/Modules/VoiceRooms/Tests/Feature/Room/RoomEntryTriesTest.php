<?php

namespace Modules\VoiceRooms\Tests\Feature\Room;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Cache\RateLimiter;
use Illuminate\Support\Facades\RateLimiter as Limiter;
use PHPUnit\Framework\Attributes\DataProvider;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * The tries on entering a room locked with a password.
 */
class RoomEntryTriesTest extends TestCase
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

    protected function tearDown(): void
    {
        $this->travelBack();
        parent::tearDown();
    }

    public static function stores(): array
    {
        return ['the default store' => [null], 'a file store' => ['rl_file']];
    }

    private function useStore(?string $store): void
    {
        if ($store === null) {
            return;
        }
        $path = storage_path('framework/cache/rl-test-' . uniqid());
        config(['cache.stores.rl_file' => ['driver' => 'file', 'path' => $path, 'lock_path' => $path]]);
        // the same limiter on the other store: a new one would not know the base's named limits (throttle:api)
        (new \ReflectionProperty(RateLimiter::class, 'cache'))->setValue(app(RateLimiter::class), Cache::store('rl_file'));
    }

    private function enterWith(User $user, int $roomId, string $pass)
    {
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
        Sanctum::actingAs($user);

        return $this->postJson('/api/rooms/enter_room', ['room_id' => $roomId, 'room_pass' => $pass]);
    }

    private function lockedRoom(): int
    {
        return $this->roomOwnedBy(User::factory()->create(), ['room_pass' => '482913']);
    }

    #[DataProvider('stores')]
    public function test_tries_at_one_room(?string $store): void
    {
        $this->useStore($store);
        $person = User::factory()->create();
        $room = $this->lockedRoom();

        for ($i = 1; $i <= 5; $i++) {
            $this->assertSame(410, $this->enterWith($person, $room, '111111')->getStatusCode(), "try {$i}");
        }
        $this->assertSame(429, $this->enterWith($person, $room, '111111')->getStatusCode());
        $this->assertSame(429, $this->enterWith($person, $room, '482913')->getStatusCode());

        $this->travel(11)->minutes();

        $this->assertSame(200, $this->enterWith($person, $room, '482913')->getStatusCode());
    }

    #[DataProvider('stores')]
    public function test_tries_at_several_rooms(?string $store): void
    {
        $this->useStore($store);
        $person = User::factory()->create();

        for ($i = 1; $i <= 20; $i++) {
            $this->assertSame(410, $this->enterWith($person, $this->lockedRoom(), '111111')->getStatusCode(), "room {$i}");
        }
        $last = $this->lockedRoom();
        $this->assertSame(429, $this->enterWith($person, $last, '111111')->getStatusCode());
        $this->assertSame(429, $this->enterWith($person, $last, '482913')->getStatusCode());
    }

    #[DataProvider('stores')]
    public function test_tries_of_another_person(?string $store): void
    {
        $this->useStore($store);
        $person = User::factory()->create();
        $other = User::factory()->create();
        $room = $this->lockedRoom();

        for ($i = 0; $i < 6; $i++) {
            $this->enterWith($person, $room, '111111');
        }
        $this->assertSame(429, $this->enterWith($person, $room, '482913')->getStatusCode());

        $this->assertSame(410, $this->enterWith($other, $room, '111111')->getStatusCode());
        $this->assertSame(200, $this->enterWith($other, $room, '482913')->getStatusCode());
    }

    #[DataProvider('stores')]
    public function test_open_rooms(?string $store): void
    {
        $this->useStore($store);
        $person = User::factory()->create();
        $emptyText = $this->roomOwnedBy(User::factory()->create(), ['room_pass' => '']);
        $empty = $this->roomOwnedBy(User::factory()->create(), ['room_pass' => null]);

        for ($i = 1; $i <= 30; $i++) {
            $this->assertSame(200, $this->enterWith($person, $emptyText, '')->getStatusCode(), "text {$i}");
            $this->assertSame(200, $this->enterWith($person, $empty, '')->getStatusCode(), "null {$i}");
        }

        $locked = $this->lockedRoom();
        for ($i = 1; $i <= 5; $i++) {
            $this->assertSame(410, $this->enterWith($person, $locked, '111111')->getStatusCode(), "wrong {$i}");
        }
        $this->assertSame(429, $this->enterWith($person, $locked, '111111')->getStatusCode());
    }

    #[DataProvider('stores')]
    public function test_entries_with_no_password(?string $store): void
    {
        $this->useStore($store);
        $person = User::factory()->create();
        $locked = $this->lockedRoom();

        for ($i = 1; $i <= 30; $i++) {
            $this->withoutMiddleware([\App\Http\Middleware\CheckLatestToken::class, \App\Http\Middleware\UpdateLastSeen::class]);
            Sanctum::actingAs($person);
            $this->assertSame(409, $this->postJson('/api/rooms/enter_room', ['room_id' => $locked])->getStatusCode(), "ask {$i}");
        }
        $this->assertSame(410, $this->enterWith($person, $locked, '111111')->getStatusCode());
        $this->assertSame(200, $this->enterWith($person, $locked, '482913')->getStatusCode());
    }

    #[DataProvider('stores')]
    public function test_many_people_at_one_room(?string $store): void
    {
        $this->useStore($store);
        $room = $this->lockedRoom();
        for ($p = 1; $p <= 12; $p++) {
            $person = User::factory()->create();
            for ($i = 1; $i <= 5; $i++) {
                $this->assertSame(410, $this->enterWith($person, $room, '111111')->getStatusCode(), "person {$p}, try {$i}");
            }
        }

        $late = User::factory()->create();
        $this->assertSame(410, $this->enterWith($late, $room, '111111')->getStatusCode());
        $refused = $this->enterWith($late, $room, '111111');
        $this->assertSame(429, $refused->getStatusCode());
        $this->assertNotEmpty($refused->headers->get('Retry-After'));

        $this->assertSame(200, $this->enterWith(User::factory()->create(), $room, '482913')->getStatusCode());
        $this->assertSame(410, $this->enterWith($late, $this->lockedRoom(), '111111')->getStatusCode());
    }

    #[DataProvider('stores')]
    public function test_right_entries_of_many_people(?string $store): void
    {
        $this->useStore($store);
        $room = $this->lockedRoom();

        for ($i = 1; $i <= 62; $i++) {
            $this->assertSame(200, $this->enterWith(User::factory()->create(), $room, '482913')->getStatusCode(), "right one {$i}");
        }
        $person = User::factory()->create();
        for ($i = 1; $i <= 5; $i++) {
            $this->assertSame(410, $this->enterWith($person, $room, '111111')->getStatusCode(), "wrong {$i}");
        }
        $this->assertSame(429, $this->enterWith($person, $room, '111111')->getStatusCode());
    }

    #[DataProvider('stores')]
    public function test_tries_at_the_same_time(?string $store): void
    {
        $this->useStore($store);
        $this->assertTrue(method_exists('Modules\\VoiceRooms\\Support\\RoomDoor', 'reserveTry'));
        $door = new \ReflectionMethod(\Modules\VoiceRooms\Support\RoomDoor::class, 'reserveTry');
        $door->setAccessible(true);

        $waits = [];
        for ($i = 0; $i < 12; $i++) {
            $waits[] = $door->invoke(null, 77, 1001);
        }

        $this->assertSame(5, count(array_filter($waits, fn ($w) => $w === 0)));
        $this->assertSame(7, count(array_filter($waits, fn ($w) => $w > 0)));
        $this->assertSame(5, Limiter::attempts('voice_rooms:pass:77:1001'));
    }

    #[DataProvider('stores')]
    public function test_a_right_entry_after_wrong_ones(?string $store): void
    {
        $this->useStore($store);
        $person = User::factory()->create();
        $room = $this->lockedRoom();

        for ($i = 1; $i <= 4; $i++) {
            $this->assertSame(410, $this->enterWith($person, $room, '111111')->getStatusCode());
        }
        $this->assertSame(200, $this->enterWith($person, $room, '482913')->getStatusCode());

        $this->assertSame(4, Limiter::attempts("voice_rooms:pass:{$person->id}:{$room}"));
        $this->assertSame(4, Limiter::attempts("voice_rooms:pass:{$person->id}"));

        $this->assertSame(410, $this->enterWith($person, $room, '111111')->getStatusCode());
        $this->assertSame(429, $this->enterWith($person, $room, '111111')->getStatusCode());
    }
}
