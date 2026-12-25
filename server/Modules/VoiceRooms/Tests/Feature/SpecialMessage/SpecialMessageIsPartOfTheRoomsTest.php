<?php

namespace Modules\VoiceRooms\Tests\Feature\SpecialMessage;

use App\Events\Ticker;
use App\Models\Config;
use App\Models\User;
use App\Support\FeatureSwitchModules;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Modules\VoiceRooms\Jobs\AllOpeningRoomsZegoRequest;
use Modules\VoiceRooms\Jobs\SendRoomDataJob;
use Modules\VoiceRooms\SpecialMessage\SpecialMessageRegistrar;
use Tests\TestCase;

/**
 * The special message is a part of the rooms (the broadcast has its own). It flies in every room, every broadcast and
 * every other screen, through the app-wide public Pusher channel (`ticker`), not through the engine. The message of a password room or
 * a hidden room never leaves it (no ticker), it shows inside that room only. While the old add-on module is on, the rooms register none of it.
 * Real commits (no DatabaseTransactions): the send owns its transaction.
 */
class SpecialMessageIsPartOfTheRoomsTest extends TestCase
{
    use \Tests\Concerns\AppliesPanelBans;
    use \Modules\VoiceRooms\Tests\Concerns\BuildsRoomsAndStreams;

    /** @var list<int> */
    private array $users = [];
    /** @var list<int> */
    private array $rooms = [];

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('app_features')->where('slug', 'special_message')->delete();
        Config::updateOrCreate(['name' => 'special_message_coin'], ['value' => '50']);
        Cache::flush();
    }

    protected function tearDown(): void
    {
        SpecialMessageRegistrar::$oldModuleProbe = null;
        DB::table('user_coin_logs')->whereIn('user_id', $this->users)->delete();
        DB::table('rooms')->whereIn('id', $this->rooms)->delete();
        DB::table('users')->whereIn('id', $this->users)->delete();
        Config::where('name', 'special_message_coin')->delete();
        Cache::flush();
        parent::tearDown();
    }

    private function user(array $a = []): User
    {
        $u = $this->appUser($a + ['notification_id' => null]);
        $this->users[] = $u->id;

        return $u;
    }

    private function room(array $attributes = []): int
    {
        return $this->rooms[] = $this->roomOwnedBy($this->user(), $attributes);
    }

    private function send(User $sender, int $room)
    {
        $this->withoutMiddleware([\App\Http\Middleware\CheckLatestToken::class, \App\Http\Middleware\UpdateLastSeen::class]);
        Sanctum::actingAs($sender);

        return $this->postJson('/api/special-message', ['room_id' => $room, 'message' => 'qa-flying']);
    }

    /** @return list<array> the payloads of the tickers the queued sends emit */
    private function tickersOfQueuedSends(): array
    {
        $out = [];
        Event::fake([Ticker::class]);
        foreach (Queue::pushed(AllOpeningRoomsZegoRequest::class) as $job) {
            $job->handle();
        }
        // collects, never asserts: none at all is an answer here (a password or hidden room sends no ticker)
        Event::dispatched(Ticker::class, function (Ticker $t) use (&$out) {
            $out[] = json_decode(json_encode($t), true);

            return true;
        });

        return $out;
    }

    public function test_the_switch_row_and_the_route_are_the_rooms_own(): void
    {
        $manifest = json_decode((string) file_get_contents(module_path('VoiceRooms', 'feature.json')), true);
        $this->assertContains('special_message', $manifest['legacy_switches']);
        $this->assertSame('VoiceRooms', FeatureSwitchModules::moduleOf()['special_message'] ?? null);

        $prefix = trim('api/' . trim((string) config('app.api_prefix'), '/'), '/');
        $action = null;
        foreach (Route::getRoutes() as $route) {
            if ($route->uri() === $prefix . '/special-message' && in_array('POST', $route->methods(), true)) {
                $action = $route->getActionName();
            }
        }
        $this->assertSame(\Modules\VoiceRooms\SpecialMessage\SpecialMessageController::class . '@send', $action);
    }

    public function test_a_message_flies_on_the_app_channel_with_the_rooms_card_and_never_through_the_engine(): void
    {
        Queue::fake();
        $room = $this->room();
        $sender = $this->user(['coin_balance' => 500]);

        $this->send($sender, $room)->assertOk();

        Queue::assertPushed(AllOpeningRoomsZegoRequest::class, 1);
        Queue::assertNotPushed(SendRoomDataJob::class);
        $tickers = $this->tickersOfQueuedSends();
        $this->assertCount(1, $tickers);
        $this->assertSame('qa-flying', $tickers[0]['data']['messageContent']['umsg'] ?? null, json_encode($tickers));
        $this->assertSame($room, $tickers[0]['data']['messageContent']['room']['id'] ?? null);
        // every open app gets it: the sender's public name comes with it so none of them asks the server who sent it
        $this->assertSame((string) $sender->name, $tickers[0]['data']['messageContent']['sender']['name'] ?? null);
        $this->assertArrayHasKey('image', $tickers[0]['data']['messageContent']['sender']);
        $this->assertSame(450, (int) DB::table('users')->where('id', $sender->id)->value('coin_balance'));
    }

    /** @return list<array{room:int, content:array}> the in-room frames the send queued on the engine */
    private function inRoomFrames(): array
    {
        $out = [];
        foreach (Queue::pushed(SendRoomDataJob::class) as $job) {
            $read = fn (string $f) => (new \ReflectionProperty($job, $f))->getValue($job);
            foreach ($read('jsonFrames') as $json) {
                $out[] = ['room' => (int) $read('roomId'), 'content' => json_decode($json, true)['messageContent'] ?? []];
            }
        }

        return $out;
    }

    /** The message of a password room or a hidden room never leaves it; it shows inside that room only */
    private function assertStaysInsideTheRoom(int $room, User $sender): void
    {
        $this->send($sender, $room)->assertOk();

        Queue::assertNotPushed(AllOpeningRoomsZegoRequest::class);
        $this->assertSame([], $this->tickersOfQueuedSends(), 'nothing on the public ticker');
        $frames = $this->inRoomFrames();
        $this->assertCount(1, $frames, 'one frame, to the people inside the room');
        $this->assertSame($room, $frames[0]['room']);
        $this->assertSame('specialMessage', $frames[0]['content']['message'] ?? null);
        $this->assertSame('qa-flying', $frames[0]['content']['umsg'] ?? null);
        $this->assertSame(450, (int) DB::table('users')->where('id', $sender->id)->value('coin_balance'), 'it is still a paid message');
    }

    public function test_a_password_room_message_does_not_fly_out_of_the_room(): void
    {
        Queue::fake();

        $this->assertStaysInsideTheRoom($this->room(['room_pass' => '1234']), $this->user(['coin_balance' => 500]));
    }

    public function test_a_hidden_room_message_does_not_fly_out_of_the_room(): void
    {
        Queue::fake();
        $owner = $this->user();
        $this->rooms[] = $room = $this->roomOwnedBy($owner);
        // the owner hides his room (the VIP privilege answers `hide_room`; here the answer is given directly, the registry is put back after)
        $parts = new \ReflectionProperty(\App\Support\UserPayload::class, 'parts');
        $saved = $parts->getValue();
        $this->beforeApplicationDestroyed(fn () => $parts->setValue(null, $saved));
        \App\Support\UserPayload::register('hide_room', \App\Support\UserPayload::registered()['hide_room'] ?? 'qa', fn ($subject) => (int) ($subject->id ?? 0) === (int) $owner->id);

        $this->assertStaysInsideTheRoom($room, $this->user(['coin_balance' => 500]));
    }

    public function test_an_ordinary_room_message_flies_and_is_not_sent_into_the_room_twice(): void
    {
        Queue::fake();
        $room = $this->room();

        $this->send($this->user(['coin_balance' => 500]), $room)->assertOk();

        Queue::assertPushed(AllOpeningRoomsZegoRequest::class, 1);
        Queue::assertNotPushed(SendRoomDataJob::class);
        $tickers = $this->tickersOfQueuedSends();
        $this->assertCount(1, $tickers);
        $this->assertSame($room, $tickers[0]['data']['messageContent']['room']['id'] ?? null);
        $this->assertFalse($tickers[0]['data']['messageContent']['ps'] ?? null);
    }

    public function test_while_the_old_add_on_is_on_the_rooms_register_none_of_it(): void
    {
        SpecialMessageRegistrar::$oldModuleProbe = fn (): bool => true;
        $before = count(Route::getRoutes()->getRoutes());

        SpecialMessageRegistrar::boot($this->app);

        $this->assertSame($before, count(Route::getRoutes()->getRoutes()));
    }
}
