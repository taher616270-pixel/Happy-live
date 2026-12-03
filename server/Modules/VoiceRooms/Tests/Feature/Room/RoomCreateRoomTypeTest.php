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
 * rooms/{owner}/edit refuses a room_type that is not an enabled RoomCategory;
 * rooms/create stored whatever it was sent, so a room could carry a category
 * that does not exist and drop out of every category filter (#88).
 */
class RoomCreateRoomTypeTest extends TestCase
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
        foreach (['users', 'rooms', 'configs', 'room_categories', 'user_coin_logs'] as $t) {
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

    private function buyer(): User
    {
        $user = User::factory()->create();
        DB::table('users')->where('id', $user->id)->update(['coin_balance' => 1000]);
        Sanctum::actingAs($user);

        return $user;
    }

    /** A type as the app is offered it: a category under a class. */
    private function category(bool $enabled): int
    {
        $classId = DB::table('room_categories')->insertGetId([
            'parent_id' => 0, 'name' => 'QA class', 'enable' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return DB::table('room_categories')->insertGetId([
            'parent_id' => $classId, 'name' => 'QA type', 'enable' => $enabled ? 1 : 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /**
     * #322: room_cover is required at create now, so every payload below
     * carries one - these tests are about the room_type refusal, not the
     * (separately pinned) missing-cover refusal.
     */
    private function assertRefusedWithoutCharge(User $buyer, array $payload): void
    {
        $response = $this->post('api/rooms/create', $payload + ['room_cover' => $this->fakeRoomCover()])->assertStatus(400);
        $this->assertSame('type not found', strtolower((string) $response->json('message')));

        $this->assertSame(0, DB::table('rooms')->where('uid', $buyer->id)->count(), 'a room was stored');
        $this->assertSame(1000, (int) DB::table('users')->where('id', $buyer->id)->value('coin_balance'), 'the buyer was charged');
        $this->assertSame(0, DB::table('user_coin_logs')->where('user_id', $buyer->id)->count());
    }

    public function test_a_room_type_that_does_not_exist_is_refused_before_the_charge(): void
    {
        $buyer = $this->buyer();
        $missing = (int) DB::table('room_categories')->max('id') + 1000;

        $this->assertRefusedWithoutCharge($buyer, ['room_name' => 'QA', 'type' => 'audio', 'room_type' => (string) $missing]);
        $this->assertRefusedWithoutCharge($buyer, ['room_name' => 'QA', 'type' => 'audio', 'room_type' => 'anything']);
    }

    public function test_a_disabled_room_type_is_refused_like_the_edit_refuses_it(): void
    {
        $buyer = $this->buyer();

        $this->assertRefusedWithoutCharge($buyer, ['room_name' => 'QA', 'type' => 'audio', 'room_type' => (string) $this->category(false)]);
    }

    public function test_an_enabled_room_type_is_stored(): void
    {
        $buyer = $this->buyer();
        $type = $this->category(true);

        $this->post('api/rooms/create', ['room_name' => 'QA', 'type' => 'audio', 'room_type' => (string) $type, 'room_cover' => $this->fakeRoomCover()])
            ->assertOk();

        $this->assertSame((string) $type, (string) DB::table('rooms')->where('uid', $buyer->id)->value('room_type'));
    }

    /** Rooms are audio rooms only since the live split: a create of another type is refused, nothing is stored and nobody is charged (a live broadcast is created by the live feature). */
    public function test_a_create_of_another_type_than_audio_is_refused_and_stores_nothing(): void
    {
        $buyer = $this->buyer();

        $this->post('api/rooms/create', ['room_name' => 'QA', 'type' => 'live', 'room_type' => '', 'room_cover' => $this->fakeRoomCover()])->assertStatus(400);

        $this->assertSame(0, DB::table('rooms')->where('uid', $buyer->id)->count());
    }

    /** The picker must not offer a type the create then refuses. */
    public function test_the_type_picker_offers_only_enabled_types(): void
    {
        $this->buyer();
        $on = $this->category(true);
        $off = $this->category(false);

        $ids = collect($this->getJson('api/room_category/types')->assertOk()->json('data'))->pluck('id')->all();

        $this->assertContains($on, $ids);
        $this->assertNotContains($off, $ids);
    }
}
