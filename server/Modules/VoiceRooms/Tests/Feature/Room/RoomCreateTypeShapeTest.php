<?php

namespace Modules\VoiceRooms\Tests\Feature\Room;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Modules\VoiceRooms\Tests\Support\FakesRoomCoverUpload;
use Tests\TestCase;

/**
 * RoomController::store checked the type with a loose in_array, and in PHP 8
 * `true == 'audio'`. create(..., string $type) then turned true into "1": no
 * "you already have a room" hit, no charge (the charge runs on 'audio'), and a
 * dead room of type "1" nobody can enter - as many per account as requests
 * sent, each one burning a numid and a GD-rendered cover (#91).
 */
class RoomCreateTypeShapeTest extends TestCase
{
    use DatabaseTransactions;
    use FakesRoomCoverUpload;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('requires the MySQL test database');
        }
        foreach (['users', 'rooms', 'configs', 'user_coin_logs'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing");
            }
        }

        Cache::flush();
        Queue::fake();
        Storage::fake('images');

        foreach (['paid_room' => '1', 'paid_room_amount' => '500'] as $name => $value) {
            DB::table('configs')->updateOrInsert(['name' => $name], ['value' => $value]);
        }

        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
    }

    public function test_a_type_that_is_not_exactly_audio_or_live_is_refused(): void
    {
        $user = User::factory()->create();
        DB::table('users')->where('id', $user->id)->update(['coin_balance' => 1000]);
        Sanctum::actingAs($user);

        foreach ([true, 1, 0, false, ['audio'], 'Audio', 'audio1'] as $type) {
            $this->post('api/rooms/create', ['room_name' => 'X', 'type' => $type, 'room_cover' => $this->fakeRoomCover()])
                ->assertStatus(400);
        }
        // The measured attack: the same request twice.
        $this->post('api/rooms/create', ['room_name' => 'X', 'type' => true, 'room_cover' => $this->fakeRoomCover()])->assertStatus(400);

        $this->assertSame(0, DB::table('rooms')->where('uid', $user->id)->count(), 'a room was created');
        $this->assertSame(1000, (int) DB::table('users')->where('id', $user->id)->value('coin_balance'));
    }

    public function test_audio_and_an_omitted_type_still_create(): void
    {
        // a live stream is not made here any more (live split, 10-26): audio and an omitted type are the two that create
        foreach ([['type' => 'audio'], []] as $payload) {
            $user = User::factory()->create();
            DB::table('users')->where('id', $user->id)->update(['coin_balance' => 1000]);
            Sanctum::actingAs($user);

            $this->post('api/rooms/create', ['room_name' => 'X', 'room_cover' => $this->fakeRoomCover()] + $payload)->assertOk();

            $this->assertSame(
                [$payload['type'] ?? 'audio'],
                DB::table('rooms')->where('uid', $user->id)->pluck('type')->all()
            );
        }
    }
}
