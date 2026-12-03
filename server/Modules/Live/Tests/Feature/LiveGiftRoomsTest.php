<?php

namespace Modules\Live\Tests\Feature;

use App\Models\User;
use Modules\VoiceRooms\Gifts\Support\GiftRooms;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Live\Models\LiveStream;
use Modules\Live\Services\LiveGiftRooms;
use Modules\VoiceRooms\Entities\Room;
use Tests\TestCase;

/**
 * A gift can be sent to a running live stream (the GiftRooms port, kind 'live'): the live feature answers for the ids of its own table and
 * leaves every other id to the binding it wraps; the stream's totals grow with one atomic statement (two gifts at once both count - proved with
 * real processes); an ended stream is not a place for a gift; the room add-ons never see a stream.
 */
class LiveGiftRoomsTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        if (! \Illuminate\Support\Facades\Schema::hasColumn('f_live__streams', 'diamonds')) {
            $this->markTestSkipped('migrate the test database: f_live__streams.diamonds is missing');
        }
    }

    private function stream(array $attrs = []): LiveStream
    {
        $owner = User::factory()->create(['uid' => (string) random_int(10000000, 99999999)]);

        return LiveStream::query()->create($attrs + ['owner_id' => $owner->id, 'title' => 'qa-stream-' . uniqid(), 'is_live' => true, 'is_broadcasting' => true]);
    }

    public function test_the_port_is_wrapped_by_the_live_feature(): void
    {
        $this->assertInstanceOf(LiveGiftRooms::class, app(GiftRooms::class));
    }

    public function test_a_running_stream_is_found_by_its_id_and_by_its_host_as_kind_live(): void
    {
        $stream = $this->stream(['session' => 40, 'diamonds' => 900]);

        foreach ([app(GiftRooms::class)->find(null, $stream->id, GiftRooms::KIND_LIVE), app(GiftRooms::class)->find($stream->owner_id, null, GiftRooms::KIND_LIVE)] as $room) {
            $this->assertNotNull($room);
            $this->assertSame('live', $room->type);
            $this->assertSame($stream->id, $room->id);
            $this->assertSame((int) $stream->owner_id, $room->uid);
            $this->assertSame(40, (int) $room->session);
            $this->assertSame(900, $room->lifetimeDiamonds);
        }
    }

    public function test_an_ended_stream_and_a_missing_id_are_not_places_for_a_gift(): void
    {
        $ended = $this->stream(['is_live' => false]);

        $this->assertNull(app(GiftRooms::class)->find(null, $ended->id, GiftRooms::KIND_LIVE));
        $this->assertNull(app(GiftRooms::class)->find(null, 2000000000, GiftRooms::KIND_LIVE));
    }

    public function test_a_gift_grows_the_session_and_the_lifetime_total_together(): void
    {
        $stream = $this->stream(['session' => 10, 'diamonds' => 100]);
        $rooms = app(GiftRooms::class);

        $room = $rooms->find(null, $stream->id, GiftRooms::KIND_LIVE);
        $rooms->addSession($room, 25);
        $rooms->incrementSession($stream->id, 5, GiftRooms::KIND_LIVE);
        $rooms->refreshLifetime($room);

        $fresh = $stream->fresh();
        $this->assertSame(40, $fresh->session);
        $this->assertSame(130, $fresh->diamonds);
        $this->assertSame(130, $room->lifetimeDiamonds);
    }

    public function test_a_room_id_still_goes_to_the_rooms_and_the_stream_never_reaches_the_rooms_side_effects(): void
    {
        $stream = $this->stream();
        $rooms = app(GiftRooms::class);

        // no top-users board, no room level for a stream: nothing is asked of the rooms (and nothing throws)
        $rooms->creditTopUser($stream->id, 1, 10, GiftRooms::KIND_LIVE);
        $rooms->levelUp($stream->id, 10, GiftRooms::KIND_LIVE);
        $rooms->giftSettled($rooms->find(null, $stream->id, GiftRooms::KIND_LIVE), 1, 10);

        $this->assertSame($stream->title, $rooms->names([$stream->id], GiftRooms::KIND_LIVE)[$stream->id]);
        $this->assertSame($stream->id, $rooms->resolveId($stream->id, GiftRooms::KIND_LIVE));
    }

    private function roomOf(User $owner, ?int $id = null): Room
    {
        return Room::query()->create(array_filter(['id' => $id, 'uid' => $owner->id, 'numid' => random_int(1000000, 9999999), 'room_name' => 'r-' . uniqid(), 'type' => 'audio']));
    }

    /** a room and a stream that share an id: the kind the sender names decides, never the number (the case the money review found) */
    public function test_a_gift_to_a_voice_room_whose_id_equals_a_running_stream_id_goes_to_the_room(): void
    {
        $owner = User::factory()->create(['uid' => (string) random_int(10000000, 99999999)]);
        $room = $this->roomOf($owner);
        $other = User::factory()->create(['uid' => (string) random_int(10000000, 99999999)]);
        $stream = LiveStream::query()->create(['id' => $room->id, 'owner_id' => $other->id, 'title' => 'x', 'is_live' => true, 'is_broadcasting' => true, 'session' => 5, 'diamonds' => 50]);
        $rooms = app(GiftRooms::class);

        $asRoom = $rooms->find(null, (int) $room->id);
        $this->assertNotNull($asRoom);
        $this->assertSame('audio', $asRoom->type, 'the sender meant the voice room');
        $this->assertSame((int) $owner->id, $asRoom->uid);
        $this->assertSame('room', $asRoom->kind);

        $asStream = $rooms->find(null, (int) $room->id, GiftRooms::KIND_LIVE);
        $this->assertSame('live', $asStream->type);
        $this->assertSame((int) $other->id, $asStream->uid);

        // the writes on the room's id never touch the stream
        $rooms->incrementSession((int) $room->id, 40);
        $rooms->creditTopUser((int) $room->id, (int) $owner->id, 7);
        $this->assertSame(5, $stream->fresh()->session, 'a lucky gift to the room grew the stream');
        $this->assertSame(50, $stream->fresh()->diamonds);
        $this->assertSame((int) $room->id, $rooms->resolveId((int) $room->id), 'the room number resolves as a room');
    }

    public function test_a_user_who_hosts_a_room_and_a_stream_is_asked_about_the_one_the_sender_named(): void
    {
        $owner = User::factory()->create(['uid' => (string) random_int(10000000, 99999999)]);
        $room = $this->roomOf($owner);
        $stream = $this->streamOf($owner);
        $rooms = app(GiftRooms::class);

        $this->assertSame((int) $room->id, $rooms->find((int) $owner->id, null)->id, 'by default: his room');
        $this->assertSame((int) $room->id, $rooms->findWithMics((int) $owner->id, null)->id);
        $this->assertSame((int) $stream->id, $rooms->find((int) $owner->id, null, GiftRooms::KIND_LIVE)->id, 'named: his stream');
        $this->assertSame((int) $stream->id, $rooms->findWithMics((int) $owner->id, null, GiftRooms::KIND_LIVE)->id);
    }

    public function test_an_ended_stream_takes_no_gift_even_when_named(): void
    {
        $stream = $this->stream(['is_live' => false, 'session' => 3, 'diamonds' => 30]);

        app(GiftRooms::class)->incrementSession($stream->id, 99, GiftRooms::KIND_LIVE);

        $this->assertSame(3, $stream->fresh()->session);
        $this->assertSame(30, $stream->fresh()->diamonds);
    }

    private function streamOf(User $owner): LiveStream
    {
        return LiveStream::query()->create(['owner_id' => $owner->id, 'title' => 'qa-' . uniqid(), 'is_live' => true, 'is_broadcasting' => true]);
    }

    public function test_the_end_of_a_broadcast_starts_the_session_over_and_keeps_the_lifetime_total(): void
    {
        $stream = $this->stream(['session' => 70, 'diamonds' => 700]);

        app(\Modules\Live\Services\StreamLifecycle::class)->end($stream);

        $fresh = $stream->fresh();
        $this->assertSame(0, $fresh->session);
        $this->assertSame(700, $fresh->diamonds);
        $this->assertFalse($fresh->is_live);
    }

    /** real processes, committed rows: the total is exactly the sum of every gift, none lost to a read-modify-write */
    public function test_gifts_sent_at_the_same_moment_all_count(): void
    {
        DB::commit();   // the workers are other connections: they see only what is committed
        DB::beginTransaction();
        $owner = User::factory()->create(['uid' => (string) random_int(10000000, 99999999)]);
        DB::commit();
        $stream = LiveStream::query()->create(['owner_id' => $owner->id, 'title' => 'qa-race-' . uniqid(), 'is_live' => true]);

        $workers = 5;
        $gifts = 20;
        $amount = 3;
        $processes = [];
        $database = (string) DB::connection()->getDatabaseName();
        for ($i = 0; $i < $workers; $i++) {
            $cmd = [PHP_BINARY, base_path('Modules/Live/Tests/Concurrency/gift_worker.php'), $database, (string) $stream->id, (string) $gifts, (string) $amount];
            $proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path());
            $processes[] = [$proc, $pipes];
        }
        $out = [];
        foreach ($processes as [$proc, $pipes]) {
            $out[] = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
            proc_close($proc);
        }

        try {
            foreach ($out as $line) {
                $this->assertStringContainsString('DONE ' . $gifts, $line);
            }
            $fresh = $stream->fresh();
            $this->assertSame($workers * $gifts * $amount, $fresh->session, 'session lost a gift');
            $this->assertSame($workers * $gifts * $amount, $fresh->diamonds, 'diamonds lost a gift');
        } finally {
            LiveStream::query()->whereKey($stream->id)->delete();
            $owner->forceDelete();
        }
    }
}
