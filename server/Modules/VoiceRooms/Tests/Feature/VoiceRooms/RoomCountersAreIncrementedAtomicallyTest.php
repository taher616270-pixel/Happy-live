<?php

namespace Modules\VoiceRooms\Tests\Feature\VoiceRooms;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\VoiceRooms\Entities\Room;
use Modules\VoiceRooms\Entities\RoomTopUser;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * The rule: never `+=` and save() a counter column of a model loaded earlier (a second writer's gift is lost).
 * The room's `session` (the diamonds of the session, in every gift frame) and the top user's `coins` are incremented by one atomic UPDATE.
 */
#[Group('needs:Gifts')]
class RoomCountersAreIncrementedAtomicallyTest extends TestCase
{
    use \Modules\VoiceRooms\Tests\Support\RequiresFeatures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireFeatures('Gifts');
    }

    use DatabaseTransactions;

    private function aRoom(): int
    {
        $owner = DB::table('users')->insertGetId(['name' => 'owner ' . uniqid(), 'email' => uniqid() . '@example.test', 'password' => 'x']);

        return DB::table('rooms')->insertGetId([
            'uid' => $owner, 'mode' => 1, 'type' => 'audio', 'numid' => random_int(1000000, 9000000), 'room_name' => 'QA',
            'room_status' => 1, 'muted_users' => '', 'session' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_two_stale_copies_of_a_room_both_count_their_gift(): void
    {
        $id = $this->aRoom();
        $first = Room::findOrFail($id);
        $second = Room::findOrFail($id);

        $first->incrementQuietly('session', 100);
        $second->incrementQuietly('session', 40);

        $this->assertSame(140, (int) DB::table('rooms')->where('id', $id)->value('session'), 'a gift sent at the same moment as another is not lost');
        $this->assertSame(40, (int) $second->session, 'the copy in memory moves by its own increment only');
    }

    public function test_the_top_user_coins_of_two_gifts_at_once_both_count(): void
    {
        $roomId = $this->aRoom();
        $user = DB::table('users')->insertGetId(['name' => 'gifter ' . uniqid(), 'email' => uniqid() . '@example.test', 'password' => 'x']);
        $a = RoomTopUser::query()->firstOrCreate(['room_id' => $roomId, 'user_id' => $user]);
        $b = RoomTopUser::query()->where('id', $a->id)->first();

        $a->increment('coins', 30);
        $b->increment('coins', 12);

        $this->assertSame(42, (int) DB::table('room_top_users')->where('id', $a->id)->value('coins'));
    }

    public function test_no_gift_path_adds_to_the_room_session_or_the_top_users_coins_from_a_loaded_copy(): void
    {
        $offenders = [];
        foreach (['Modules/VoiceRooms/Gifts/Services/GiftLogService.php', 'Modules/VoiceRooms/Services/EloquentGiftRooms.php', 'Modules/VoiceRooms/Jobs/UpdateRoomCoinsJob.php'] as $file) {
            $source = (string) file_get_contents(base_path($file));
            $source = preg_replace('#^\s*//.*$#m', '', $source);
            if (preg_match('/->session\s*\+=|->coins\s*\+=/', $source, $m)) {
                $offenders[] = $file . ' (' . trim($m[0]) . ')';
            }
        }

        $this->assertSame([], $offenders);
    }
}
