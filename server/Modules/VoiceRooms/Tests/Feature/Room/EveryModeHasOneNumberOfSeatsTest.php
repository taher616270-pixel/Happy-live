<?php

namespace Modules\VoiceRooms\Tests\Feature\Room;

use App\Http\Middleware\CheckLatestToken;
use App\Http\Middleware\GeneralBanMiddleware;
use App\Http\Middleware\UpdateLastSeen;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Modules\VoiceRooms\Services\RoomModeService;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * A mode has one number of seats: its card, its name in the panel, and the last seat the server lets a guest take. The app's side of the same table is
 * `app/test/features/room/every_mode_has_one_number_of_seats_test.dart`: change the two together.
 */
class EveryModeHasOneNumberOfSeatsTest extends TestCase
{
    use DatabaseTransactions;

    public const SEATS = ['1' => 16, '2' => 12, '3' => 9, '5' => 9, '6' => 2, '7' => 22, '8' => 8, '9' => 8, '10' => 20, '11' => 30, '12' => 40];

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Queue::fake();
        $this->withoutMiddleware([CheckLatestToken::class, GeneralBanMiddleware::class, UpdateLastSeen::class]);
    }

    public function test_the_table_is_the_catalogue(): void
    {
        $this->assertSame(self::SEATS, array_map(fn (array $mode): int => $mode['seats'], RoomModeService::MODES));
        foreach (RoomModeService::MODES as $id => $mode) {
            if (preg_match('/\d+/', $mode['label'], $number)) {
                $this->assertSame($mode['seats'], (int) $number[0], "the name of mode {$id}");
            }
        }
    }

    /** @return array<string, array{0: string, 1: int}> */
    public static function modes(): array
    {
        $out = [];
        foreach (self::SEATS as $id => $seats) {
            $out[RoomModeService::MODES[$id]['label']] = [(string) $id, $seats];
        }

        return $out;
    }

    #[DataProvider('modes')]
    public function test_a_guest_takes_the_last_seat_and_not_one_past_it_and_the_owner_keeps_his(string $mode, int $seats): void
    {
        [$owner, $guest, $late] = User::factory()->count(3)->create()->all();
        $room = DB::table('rooms')->insertGetId([
            'uid' => $owner->id, 'mode' => $mode, 'type' => 'audio', 'numid' => random_int(1000000, 9000000), 'room_name' => 'QA Seats', 'room_status' => 1, 'room_admin' => '',
            'muted_users' => '', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $sit = function (User $who, int $position) use ($room, $owner) {
            Sanctum::actingAs($who);

            return $this->postJson('api/rooms/up-microphone', ['room_id' => $room, 'owner_id' => $owner->id, 'position' => $position]);
        };

        $sit($owner, 0)->assertOk();
        $last = $sit($guest, $seats - 1);
        $this->assertSame(200, $last->getStatusCode(), 'the last seat: ' . $last->getContent());
        $sit($late, $seats)->assertStatus(407);
        $sit($late, 0)->assertStatus(407);

        $this->assertSame([0 => $owner->id, $seats - 1 => $guest->id], DB::table('room_microphones')->where('room_id', $room)->whereNotNull('user_id')->orderBy('position')->pluck('user_id', 'position')->map(fn ($id) => (int) $id)->all());
    }
}
