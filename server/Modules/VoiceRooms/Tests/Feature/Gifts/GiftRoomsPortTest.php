<?php

namespace Modules\VoiceRooms\Tests\Feature\Gifts;

use App\Models\User;
use Modules\VoiceRooms\Gifts\Support\GiftRoom;
use Modules\VoiceRooms\Gifts\Support\GiftRooms;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Gifts\Entities\Gift;
use Modules\VoiceRooms\Gifts\Services\GiftLogService;
use Modules\Gifts\Services\UpdateUserWhenSendGift;
use Modules\VoiceRooms\Services\EloquentGiftRooms;
use Modules\Gifts\Tests\Support\CleansCommittedGiftRows;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * The gifts feature reaches the room it sends in through the GiftRooms port (answered by the voice rooms feature), and only through it.
 * The real answer finds the room the way the send always did (by its OWNER: his audio room; by its ID: any type), keeps the PK state, the
 * picture and the owner's public number lazy (a query each, asked only on the paths that need them) and grows the session total as a
 * read-modify-write of the row. Without the rooms feature the Null answer finds no room: a room gift is refused before a coin moves, and
 * nothing else of the gifts feature depends on it.
 */
class GiftRoomsPortTest extends TestCase
{
    use CleansCommittedGiftRows;

    /** @var list<int> */
    private array $rooms = [];

    /** @var list<int> */
    private array $users = [];

    protected function tearDown(): void
    {
        DB::table('room_microphones')->whereIn('room_id', $this->rooms)->delete();
        DB::table('rooms')->whereIn('id', $this->rooms)->delete();
        DB::table('users')->whereIn('id', $this->users)->delete();
        parent::tearDown();
    }

    private function user(array $attrs = []): User
    {
        $u = User::factory()->create($attrs + ['notification_id' => null]);
        $this->users[] = $u->id;

        return $u;
    }

    private function room(User $owner, string $type = 'audio', array $extra = []): int
    {
        return $this->rooms[] = (int) DB::table('rooms')->insertGetId($extra + [
            'numid' => (string) random_int(100000, 999999) . random_int(10, 99),
            'uid' => $owner->id,
            'room_name' => 'QA-PORT-' . $type,
            'room_cover' => 'cover.png',
            'type' => $type,
            'session' => 100,
            'target_lifetime_diamonds' => 1234,
            // the charisma add-on adds this column: a server without it has none to plant
        ] + (\App\Support\SchemaProbe::hasColumn('rooms', 'charizma_status') ? ['charizma_status' => 1] : []) + [
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_a_room_is_found_by_its_owner_as_his_audio_room_and_by_its_id_whatever_its_type(): void
    {
        $owner = $this->user();
        $audio = $this->room($owner, 'audio');
        $live = $this->room($owner, 'live');
        $port = app(EloquentGiftRooms::class);

        $byOwner = $port->find($owner->id, null);
        $this->assertInstanceOf(GiftRoom::class, $byOwner);
        $this->assertSame($audio, $byOwner->id, 'by the owner it is his AUDIO room, never his live one');
        $this->assertSame($owner->id, $byOwner->uid);
        $this->assertSame('audio', $byOwner->type);
        $this->assertSame('QA-PORT-audio', $byOwner->name);
        $this->assertSame('cover.png', $byOwner->cover);
        $this->assertSame(\App\Support\SchemaProbe::hasColumn('rooms', 'charizma_status'), $byOwner->charismaOn, 'on only where the add-on added the column (and the room has it on)');

        $byId = $port->find(null, $live);
        $this->assertSame($live, $byId->id);
        $this->assertSame('live', $byId->type);

        $this->assertNull($port->find(null, 99999999), 'no such room');
        $this->assertNull($port->find($this->user()->id, null), 'an owner with no room');
        $this->assertNull($port->find(null, null));
    }

    public function test_the_session_total_grows_by_one_atomic_increment_and_the_dto_carries_it(): void
    {
        $owner = $this->user();
        $id = $this->room($owner);
        $port = app(EloquentGiftRooms::class);
        $room = $port->find(null, $id);

        $port->addSession($room, 250);

        $this->assertEquals(350, $room->session);
        $this->assertEquals(350, DB::table('rooms')->where('id', $id)->value('session'));
    }

    public function test_two_gifts_at_once_both_count_in_the_session_even_when_each_holds_a_stale_copy_of_the_room(): void
    {
        $owner = $this->user();
        $id = $this->room($owner);
        $port = app(EloquentGiftRooms::class);
        $first = $port->find(null, $id);
        $second = $port->find(null, $id); // loaded before the first gift lands: a read-modify-write of this copy would drop the first gift

        $port->addSession($first, 100);
        $port->addSession($second, 50);

        $this->assertEquals(250, DB::table('rooms')->where('id', $id)->value('session'), '100 (start) + 100 + 50');
    }

    public function test_the_top_user_coins_and_the_session_are_written_as_sql_increments_never_a_loaded_value_written_back(): void
    {
        $owner = $this->user();
        $sender = $this->user();
        $id = $this->room($owner);
        $port = app(EloquentGiftRooms::class);
        $queries = [];
        DB::listen(function ($q) use (&$queries) {
            $queries[] = strtolower($q->sql);
        });

        $port->creditTopUser($id, $sender->id, 30);
        $port->creditTopUser($id, $sender->id, 12);
        $port->addSession($port->find(null, $id), 7);

        $updates = array_values(array_filter($queries, fn ($q) => str_starts_with($q, 'update')));
        $this->assertNotEmpty($updates);
        foreach ($updates as $sql) {
            $this->assertMatchesRegularExpression('/`(coins|session)` = `(coins|session)` [+-] [\d.?]+/', $sql, 'an atomic increment: ' . $sql);
        }
        $this->assertEquals(42, DB::table('room_top_users')->where('room_id', $id)->where('user_id', $sender->id)->value('coins'));
    }

    public function test_room_rank_is_re_read_after_someone_else_moved_it(): void
    {
        $owner = $this->user();
        $id = $this->room($owner);
        $port = app(EloquentGiftRooms::class);
        $room = $port->find(null, $id);
        $this->assertSame(0, $room->lifetimeDiamonds, 'the send never selected the column: the frame figure starts from the re-read');

        \Modules\VoiceRooms\Gifts\Support\RoomRank::rebuild($id, 5000);
        $port->refreshLifetime($room);

        $this->assertSame(5000, $room->lifetimeDiamonds);
        $this->assertSame('5K', $room->sessionString());
    }

    public function test_the_microphones_report_the_first_seat_a_user_holds(): void
    {
        $owner = $this->user();
        $other = $this->user();
        $id = $this->room($owner);
        $engine = \Mockery::mock(\Modules\VoiceRooms\Contracts\StreamEngine::class);
        $engine->shouldReceive('getRoomSeats')->andReturn(['seats' => [
            ['seat_index' => 1, 'occupant_identity' => (string) $owner->id],
            ['seat_index' => 5, 'occupant_identity' => (string) $other->id],
            ['seat_index' => 3, 'occupant_identity' => (string) $other->id],
        ]]);
        $this->app->instance(\Modules\VoiceRooms\Contracts\StreamEngine::class, $engine);

        $room = app(EloquentGiftRooms::class)->findWithMics(null, $id);

        $this->assertSame([$owner->id => 1, $other->id => 3], $room->micPositions);
    }

    public function test_the_room_numbers_resolve_by_id_then_by_the_owners_id(): void
    {
        $owner = $this->user();
        $id = $this->room($owner);
        $port = app(EloquentGiftRooms::class);

        $this->assertSame($id, $port->resolveId($id));
        $this->assertSame($id, $port->resolveId($owner->id), 'an owner id that is not a room id points at his room');
        $this->assertNull($port->resolveId(98765432));
        $this->assertSame([$id => 'QA-PORT-audio'], $port->names([$id, 98765432]));
    }

    #[Group('needs:RoomPk')]
    public function test_the_pk_state_is_lazy_and_the_dto_does_not_ask_for_it_until_the_send_needs_it(): void
    {
        $owner = $this->user();
        $id = $this->room($owner);
        $port = app(EloquentGiftRooms::class);
        $room = $port->find(null, $id);

        $queries = [];
        DB::listen(function ($q) use (&$queries) {
            $queries[] = $q->sql;
        });
        $this->assertFalse($room->inPk());
        $this->assertFalse($room->lastPk());
        $this->assertNotEmpty($queries, 'the answer was fetched when it was asked for');

        $before = count($queries);
        $room->inPk();
        $room->lastPk();
        $this->assertCount($before, $queries, 'and asked once');
    }

}
