<?php

namespace Modules\VoiceRooms\Tests\Feature\Room;

use Modules\VoiceRooms\Domain\Services\RoomCreator;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Modules\VoiceRooms\Tests\Support\FakesRoomCoverUpload;
use Tests\TestCase;

/**
 * RoomController::store treats an omitted type as 'audio', but the charge only
 * ran on the literal string 'audio': measured with paid_room=1 and
 * paid_room_amount=500, a create without `type` made an audio room and the
 * balance stayed 1000.
 */
class PaidRoomCreateChargeTest extends TestCase
{
    use \Modules\VoiceRooms\Tests\Support\RequiresFeatures;

    use DatabaseTransactions;
    use FakesRoomCoverUpload;

    private const PRICE = 500;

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

        foreach (['paid_room' => '1', 'paid_room_amount' => (string) self::PRICE] as $name => $value) {
            DB::table('configs')->updateOrInsert(['name' => $name], ['value' => $value]);
        }

        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
    }

    private function buyer(int $coins): User
    {
        $user = User::factory()->create();
        DB::table('users')->where('id', $user->id)->update(['coin_balance' => $coins]);
        $user->refresh();
        Sanctum::actingAs($user);

        return $user;
    }

    private function coins(User $user): int
    {
        return (int) DB::table('users')->where('id', $user->id)->value('coin_balance');
    }

    private function ledger(User $user)
    {
        return DB::table('user_coin_logs')->where('user_id', $user->id)->where('type', 'create_room')->get();
    }

    public function test_a_create_without_type_is_charged(): void
    {
        $buyer = $this->buyer(1000);

        $this->post('api/rooms/create', ['room_name' => 'QA', 'room_cover' => $this->fakeRoomCover()])->assertStatus(200);

        $this->assertSame('audio', DB::table('rooms')->where('uid', $buyer->id)->value('type'));
        $this->assertSame(1000 - self::PRICE, $this->coins($buyer), 'an audio room made without `type` was free');

        $ledger = $this->ledger($buyer);
        $this->assertCount(1, $ledger);
        $this->assertEquals(-self::PRICE, $ledger[0]->amount);
        $this->assertEquals(1000, $ledger[0]->amount_before);
    }

    public function test_a_create_with_type_audio_is_charged(): void
    {
        $buyer = $this->buyer(1000);

        $this->post('api/rooms/create', ['room_name' => 'QA', 'type' => 'audio', 'room_cover' => $this->fakeRoomCover()])->assertStatus(200);

        $this->assertSame(1000 - self::PRICE, $this->coins($buyer));
        $this->assertCount(1, $this->ledger($buyer));
    }

    public function test_a_live_create_through_the_rooms_takes_nothing_and_makes_no_room(): void
    {
        $buyer = $this->buyer(1000);

        $this->post('api/rooms/create', ['room_name' => 'QA', 'type' => 'live', 'room_cover' => $this->fakeRoomCover()])->assertStatus(400);

        $this->assertSame(1000, $this->coins($buyer));
        $this->assertCount(0, $this->ledger($buyer));
        $this->assertSame(0, DB::table('rooms')->where('uid', $buyer->id)->count());
    }

    public function test_not_enough_coins_makes_no_room_and_takes_nothing(): void
    {
        foreach ([[], ['type' => 'audio']] as $extra) {
            $buyer = $this->buyer(self::PRICE - 1);

            $this->post('api/rooms/create', ['room_name' => 'QA', 'room_cover' => $this->fakeRoomCover()] + $extra)->assertStatus(400);

            $this->assertSame(self::PRICE - 1, $this->coins($buyer));
            $this->assertSame(0, DB::table('rooms')->where('uid', $buyer->id)->count(), 'a room was made without payment');
            $this->assertCount(0, $this->ledger($buyer));
        }
    }

    /**
     * The controller's "already have a room" check runs outside any lock, so two
     * parallel creates both pass it. Calling the service twice is the second of
     * those requests arriving after the first committed: it must be refused
     * inside the locked transaction, not charged for a second room.
     */
    public function test_a_create_that_slipped_past_the_controller_check_is_not_charged_twice(): void
    {
        $buyer = $this->buyer(1000);
        $service = app(RoomCreator::class);

        $request = fn () => tap(Request::create('api/rooms/create', 'POST', [
            'room_name' => 'QA', 'numid' => (string) random_int(1000000, 9999999),
        ]), fn (Request $r) => $r->setUserResolver(fn () => $buyer));

        $service->create($request(), $buyer, 'audio');

        $refused = null;
        try {
            $service->create($request(), $buyer, 'audio');
        } catch (\Exception $e) {
            $refused = $e;
        }

        $this->assertNotNull($refused, 'a second audio room was created');
        $this->assertSame(1, DB::table('rooms')->where('uid', $buyer->id)->where('type', 'audio')->count());
        $this->assertSame(1000 - self::PRICE, $this->coins($buyer), 'the owner paid for two rooms');
        $this->assertCount(1, $this->ledger($buyer));
    }
}
