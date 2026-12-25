<?php

namespace Modules\VoiceRooms\Tests\Feature\Charisma;

use App\Facades\CustomNotification;
use App\Http\Middleware\CheckLatestToken;
use App\Http\Middleware\UpdateLastSeen;
use App\Models\User;
use App\Support\FeatureSwitch;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Laravel\Sanctum\Sanctum;
use Modules\Gifts\Entities\Gift;
use Modules\VoiceRooms\Charisma\CharismaRegistrar;
use Modules\VoiceRooms\Charisma\RoomCharismaStore;
use Modules\VoiceRooms\Contracts\StreamEngine;
use Modules\VoiceRooms\Entities\Room;
use Modules\VoiceRooms\Gifts\Support\GiftRooms;
use Modules\VoiceRooms\Gifts\Support\RoomGiftContext;
use Modules\VoiceRooms\Services\RoomModeService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Process\Process;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * The charisma counter under a seat, written and read in a real Redis through the connection the rooms register themselves. In 1.5.245 the rooms
 * registered that connection one level too deep (`database.redis.fairluck.fairluck`), so it had no host: every write and every read failed and was
 * only logged, and the counter stayed at 0 on every server whose old charisma add-on is off. The other charisma tests put a double in the place of
 * the connection, so none of them could see it. Here only the address comes from the tests' own Redis, through the settings the server gives.
 */
class TheCounterIsWrittenInARealRedisTest extends RegressionTestCase
{
    private const PRICE = 500;

    /** @var array<string, array{0: bool, 1: mixed}> */
    private array $envBefore = [];

    private User $receiver;

    private int $roomId = 0;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Http::fake();
        CustomNotification::spy();
        $this->withoutMiddleware([CheckLatestToken::class, UpdateLastSeen::class]);

        // the same server as the tests' own Redis, given the way a server gives it
        $default = (array) config('database.redis.default');
        foreach (['HOST' => 'host', 'PORT' => 'port', 'PASSWORD' => 'password', 'DB' => 'database'] as $name => $key) {
            $this->setEnv('REDIS_FAIRLUCK_' . $name, $default[$key] ?? null);
        }

        // a server whose old add-on is off: the rooms register the connection at boot
        CharismaRegistrar::$oldModuleProbe = fn (): bool => false;
        $this->connectionsWithout('fairluck');
        CharismaRegistrar::register($this->app);
        $this->app->forgetInstance('redis');
        Redis::clearResolvedInstance('redis');

        // the owner of the room is the receiver: his counter is in the answer of the room's entrance
        $this->receiver = $this->makeUser();
        $this->roomId = (int) DB::table('rooms')->insertGetId([
            'numid' => (string) random_int(100000, 999999), 'uid' => $this->receiver->id, 'mode' => 1, 'room_name' => 'QA-REAL-COUNTER',
            'type' => 'audio', 'room_status' => 1, 'room_admin' => '', 'muted_users' => '', 'charizma_status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    protected function tearDown(): void
    {
        RoomCharismaStore::reset($this->roomId);
        CharismaRegistrar::$oldModuleProbe = null;
        foreach ($this->envBefore as $name => [$was, $value]) {
            if ($was) {
                $_SERVER[$name] = $value;
            } else {
                unset($_SERVER[$name]);
            }
        }
        parent::tearDown();
    }

    private function setEnv(string $name, mixed $value): void
    {
        $this->envBefore[$name] = [array_key_exists($name, $_SERVER), $_SERVER[$name] ?? null];
        if ($value === null) {
            unset($_SERVER[$name]);
        } else {
            $_SERVER[$name] = (string) $value;
        }
    }

    private function connectionsWithout(string $name): void
    {
        $redis = (array) config('database.redis');
        unset($redis[$name]);
        config(['database.redis' => $redis]);
    }

    /** host, port and database, where Laravel reads them */
    private function address(array $redis): array
    {
        return array_map(fn (string $key): string => (string) ($redis['fairluck'][$key] ?? 'none'), ['host' => 'host', 'port' => 'port', 'database' => 'database']);
    }

    private function addressOfTheTests(): array
    {
        $default = (array) config('database.redis.default');

        return ['host' => (string) $default['host'], 'port' => (string) $default['port'], 'database' => (string) $default['database']];
    }

    public function test_the_connection_the_rooms_register_has_an_address_and_answers(): void
    {
        $this->assertSame($this->addressOfTheTests(), $this->address((array) config('database.redis')), 'the connection of the counter has no address');
        $this->assertSame([$this->receiver->id => 7], RoomCharismaStore::increment($this->roomId, [$this->receiver->id => 7]));
        $this->assertSame(7, RoomCharismaStore::total($this->roomId, $this->receiver->id));
    }

    public function test_a_connection_that_is_already_there_is_kept_whichever_registers_first(): void
    {
        $file = require module_path('VoiceRooms', 'Config/redis.php');
        $there = ['fairluck' => ['host' => 'already-there', 'port' => '1', 'database' => '2']];

        // another feature registered it before the rooms
        $this->connectionsWithout('fairluck');
        config(['database.redis' => array_merge($there, (array) config('database.redis'))]);
        CharismaRegistrar::register($this->app);
        $this->assertSame($there['fairluck'], config('database.redis.fairluck'));

        // and another that merges the same file after them (the way of mergeConfigFrom) reads the same address
        $this->connectionsWithout('fairluck');
        CharismaRegistrar::register($this->app);
        config(['database.redis' => array_merge($file, (array) config('database.redis'))]);
        $this->assertSame($this->addressOfTheTests(), $this->address((array) config('database.redis')));
    }

    public function test_the_address_is_the_same_in_a_cached_configuration(): void
    {
        $cache = [...$this->childCacheEnv(), 'APP_ENV' => 'testing', 'REDIS_FAIRLUCK_HOST' => 'the-counters-server', 'REDIS_FAIRLUCK_PORT' => '6380', 'REDIS_FAIRLUCK_DB' => '3'];
        $child = new Process([PHP_BINARY, base_path('artisan'), 'config:cache'], base_path(), $cache, null, 180);
        $child->run();
        $this->assertSame(0, $child->getExitCode(), $child->getErrorOutput() . $child->getOutput());

        $address = ['host' => 'the-counters-server', 'port' => '6380', 'database' => '3'];
        $cached = require $this->childCacheDir() . '/config.php';
        $this->assertSame($address, $this->address($cached['database']['redis']), 'what config:cache wrote');

        // a server that boots from it: the rooms keep what is there
        config(['database.redis' => $cached['database']['redis']]);
        CharismaRegistrar::register($this->app);
        $this->assertSame($address, $this->address((array) config('database.redis')));
    }

    public function test_gifts_add_up_under_the_seat_the_entrance_reads_the_total_and_the_reset_clears_it(): void
    {
        $sender = $this->makeUser(['coin_balance' => 1000000, 'type_user' => 0]);
        foreach (['room_boom' => '0', 'close_open_gifts' => '0', 'timezone' => 'UTC', 'total_gift_price' => '1000000'] as $key => $value) {
            DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value]);
        }
        DB::table('app_features')->update(['status' => 1]);
        // a switch read a moment ago (by the test before this one) is remembered by the process for two seconds
        Cache::flush();
        FeatureSwitch::flush();
        Sanctum::actingAs($sender);
        $gift = Gift::factory()->create(['name' => 'QA-REAL-COUNTER-GIFT', 'price' => self::PRICE, 'type' => 1, 'vip_level' => 0]);

        foreach ([1, 2] as $n) {
            $response = $this->withHeaders(['Idempotency-Key' => "real-counter-{$this->roomId}-{$n}"])->postJson('/api/gifts/send', [
                'place_id' => $this->roomId, 'id' => $gift->id, 'num' => 1, 'toUid' => (string) $this->receiver->id,
            ]);
            $this->assertTrue((bool) $response->json('success'), substr((string) $response->getContent(), 0, 300));
            $this->assertSame(self::PRICE * $n, RoomCharismaStore::total($this->roomId, $this->receiver->id), "the counter after gift {$n}");
        }

        // the same request again adds nothing
        $this->withHeaders(['Idempotency-Key' => "real-counter-{$this->roomId}-2"])->postJson('/api/gifts/send', [
            'place_id' => $this->roomId, 'id' => $gift->id, 'num' => 1, 'toUid' => (string) $this->receiver->id,
        ]);
        $this->assertSame(self::PRICE * 2, RoomCharismaStore::total($this->roomId, $this->receiver->id), 'the same request again');

        Sanctum::actingAs($this->receiver);
        $entrance = $this->postJson('/api/rooms/enter_room', ['room_id' => $this->roomId]);
        $this->assertSame(self::PRICE * 2, $entrance->json('data.owner_charisma_total'), substr((string) $entrance->getContent(), 0, 300));

        $this->postJson('/api/charisma/reset', ['owner_id' => $this->receiver->id])->assertOk();
        $this->assertSame(0, RoomCharismaStore::total($this->roomId, $this->receiver->id));
        $this->assertSame(0, $this->postJson('/api/rooms/enter_room', ['room_id' => $this->roomId])->json('data.owner_charisma_total'));
    }

    /** @return array<string, array{0: string, 1: int}> */
    public static function modes(): array
    {
        $out = [];
        foreach (RoomModeService::MODES as $id => $mode) {
            $out[$mode['label']] = [(string) $id, $mode['seats']];
        }

        return $out;
    }

    /** Who sits where, as a server knows it: the engine's answer. `room_microphones` has no row there. @param array<int, int> $seats */
    private function seatsOfTheEngine(array $seats): void
    {
        $rows = [];
        foreach ($seats as $position => $userId) {
            $rows[] = ['seat_index' => $position, 'occupant_identity' => (string) $userId, 'locked' => false];
        }
        $engine = \Mockery::mock(StreamEngine::class)->shouldIgnoreMissing();
        $engine->shouldReceive('getRoomSeats')->andReturn(['seats' => $rows]);
        $this->app->instance(StreamEngine::class, $engine);
        Cache::flush();
        $this->assertSame(0, DB::table('room_microphones')->where('room_id', $this->roomId)->count());
    }

    /** who enters: a guest who was never in the room, the receiving guest after he left, and the owner after he left */
    #[DataProvider('modes')]
    public function test_whoever_enters_gets_the_total_of_the_guest_on_the_last_seat(string $mode, int $seats): void
    {
        $sender = $this->makeUser(['coin_balance' => 1000000, 'type_user' => 0]);
        [$guest, $new] = [$this->makeUser(), $this->makeUser()];
        foreach (['room_boom' => '0', 'close_open_gifts' => '0', 'timezone' => 'UTC', 'total_gift_price' => '1000000'] as $key => $value) {
            DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value]);
        }
        DB::table('app_features')->update(['status' => 1]);
        DB::table('rooms')->where('id', $this->roomId)->update(['mode' => $mode, 'charizma_timestamp' => now()->timestamp]);
        $this->seatsOfTheEngine([0 => $this->receiver->id, $seats - 1 => $guest->id]);
        FeatureSwitch::flush();
        $gift = Gift::factory()->create(['name' => 'QA-REAL-COUNTER-GIFT', 'price' => self::PRICE, 'type' => 1, 'vip_level' => 0]);
        Sanctum::actingAs($sender);
        foreach ([$this->receiver->id => 1, $guest->id => 2] as $to => $num) {
            $sent = $this->withHeaders(['Idempotency-Key' => "back-{$this->roomId}-{$to}"])->postJson('/api/gifts/send', ['place_id' => $this->roomId, 'id' => $gift->id, 'num' => $num, 'toUid' => (string) $to]);
            $this->assertTrue((bool) $sent->json('success'), substr((string) $sent->getContent(), 0, 300));
        }

        $totals = [$this->receiver->id => self::PRICE, $guest->id => self::PRICE * 2];
        foreach (['a new guest' => $new, 'the guest' => $guest, 'the owner' => $this->receiver] as $name => $who) {
            Sanctum::actingAs($who);
            foreach (['enters', 'left and came back'] as $time) {
                $entrance = $this->postJson('/api/rooms/enter_room', ['room_id' => $this->roomId]);
                $this->assertTrue((bool) $entrance->json('data.charisma_status'), substr((string) $entrance->getContent(), 0, 300));
                $this->assertEquals($totals, $entrance->json('data.receiver_charisma_totals'), "{$name} {$time}");
                $this->assertTrue((bool) $this->postJson('/api/rooms/quit_room', ['room_id' => $this->roomId])->json('success'));
            }
        }
    }

    public function test_the_totals_of_the_entrance_are_an_object_and_none_when_nobody_received_or_the_charisma_is_closed(): void
    {
        $this->seatsOfTheEngine([]);
        DB::table('rooms')->where('id', $this->roomId)->update(['charizma_timestamp' => now()->timestamp]);
        Sanctum::actingAs($this->receiver);
        $enter = fn () => $this->postJson('/api/rooms/enter_room', ['room_id' => $this->roomId]);

        $this->assertStringContainsString('"receiver_charisma_totals":{}', (string) $enter()->getContent(), 'nobody received: an empty object, never a list');
        RoomCharismaStore::increment($this->roomId, [$this->receiver->id => 40]);
        DB::table('rooms')->where('id', $this->roomId)->update(['charizma_status' => 0]);
        $this->assertStringContainsString('"receiver_charisma_totals":{}', (string) $enter()->getContent(), 'the charisma is closed');
    }

    /** 301 people received: the answer keeps to its limit and the guest on a seat is in it, though he has the least. One person or 301, it is one read of the store. */
    public function test_the_totals_of_the_entrance_have_a_limit_and_the_seated_are_in_it(): void
    {
        $room = Room::find($this->roomId);
        $this->seatsOfTheEngine([0 => $this->receiver->id, 5 => 900001]);
        RoomCharismaStore::increment($this->roomId, [900001 => 1]);
        $reads = 0;
        Redis::enableEvents();
        Redis::purge('fairluck');
        Redis::connection('fairluck')->listen(function ($command) use (&$reads): void {
            $reads += str_contains((string) json_encode($command->parameters), "room:{$this->roomId}:charisma") ? 1 : 0;
        });
        $this->assertSame([900001 => 1], RoomCharismaStore::forEntrance($room));
        $this->assertSame(1, $reads);

        RoomCharismaStore::increment($this->roomId, array_combine(range(910001, 910300), range(11, 310)));
        $reads = 0;
        $totals = RoomCharismaStore::forEntrance($room);
        $this->assertSame(1, $reads);
        $this->assertCount(RoomCharismaStore::ENTRANCE_LIMIT, $totals);
        $this->assertSame(1, $totals[900001] ?? null, 'the seated guest');
        $this->assertSame(310, $totals[910300] ?? null, 'the highest');
        $this->assertArrayNotHasKey(910001, $totals, 'the lowest of those who are not seated');
    }

    #[Group('needs:LuckyGifts')]
    public function test_a_lucky_gift_adds_the_receivers_share_under_his_seat(): void
    {
        $sender = $this->makeUser();

        (new \Modules\VoiceRooms\Gifts\Lucky\RoomLuckyPlace(GiftRooms::KIND_ROOM))->settled(new \Modules\LuckyGifts\Support\LuckySettled(
            RoomGiftContext::KIND_AUDIO, $this->roomId, $sender->id, [$this->receiver->id],
            ['total_price' => 100, 'host_percentage' => 0.1, 'coins_for_receiver' => 10, 'receiver_cut_map' => [$this->receiver->id => 10], 'place_snapshot' => ['type' => 'audio', 'table' => 'rooms', 'charisma' => true]],
            'real-counter-' . uniqid()
        ));

        $this->assertSame(10, RoomCharismaStore::total($this->roomId, $this->receiver->id));
    }
}
