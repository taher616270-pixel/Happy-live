<?php

namespace Modules\VoiceRooms\Tests\Feature\Room;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Modules\VoiceRooms\Domain\Repositories\RoomEarningsRepository;
use Nwidart\Modules\Facades\Module;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * The rooms need only their own requires (users, wallet, profile). Two more places asked for a class of an add-on that may not be installed: the room's
 * earnings repository built the room-target add-on's model in its constructor (so the owner's "charge dollar" route and the `rooms.earnings_*` calls
 * died with a class not found), and entering a room with the charisma switched on asked the charisma add-on's store (the charisma is the rooms' own now,
 * so it reads the rooms' store). Without them: no earnings, a charisma
 * total of 0, and no error.
 */
class RoomsWorkWithoutRoomTargetAndCharizmaTest extends TestCase
{
    use \Modules\VoiceRooms\Tests\Concerns\BuildsRoomsAndStreams;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function installed(string $module): bool
    {
        return Module::has($module) && Module::isEnabled($module);
    }

    /**
     * only the room-target add-on is switched off: every other isEnabled(), and every other call, goes to the real module repository. A proxy of the
     * real repository, not Module::partialMock(): that mock is built without the repository's constructor (no application inside), so where the add-on
     * IS installed (the with-needs run) the first call that reached the real code died on "runningUnitTests() on null".
     */
    private function switchRoomTargetOff(): void
    {
        $real = Module::getFacadeRoot();
        $modules = \Mockery::mock($real);
        $modules->shouldReceive('isEnabled')->andReturnUsing(fn (string $name) => $name === 'RoomTarget' ? false : $real->isEnabled($name));
        Module::swap($modules);
    }

    public function test_the_earnings_repository_builds_without_the_room_target_add_on(): void
    {
        $repo = app(RoomEarningsRepository::class);

        $this->assertInstanceOf(RoomEarningsRepository::class, $repo);
        $this->assertSame($this->installed('RoomTarget') && class_exists(\Modules\RoomTarget\Entities\RoomTargetEarning::class), RoomEarningsRepository::present());
    }

    public function test_without_the_add_on_there_are_no_earnings_and_a_cut_is_refused(): void
    {
        $this->switchRoomTargetOff();
        $this->assertFalse(RoomEarningsRepository::present(), 'the add-on is switched off for this test');
        $repo = app(RoomEarningsRepository::class);

        $this->assertNull($repo->searchRoomSalary(1));
        $this->assertTrue($repo->incrementCutAmount(1, 5));
        $this->expectExceptionMessage('Low Balance');
        $repo->lockAndIncrementCutAmount(1, 5);
    }

    public function test_the_owners_charge_route_answers_instead_of_a_500_without_the_add_on(): void
    {
        $this->switchRoomTargetOff();
        $this->assertFalse(RoomEarningsRepository::present(), 'the add-on is switched off for this test');
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->fail('needs the MySQL schema');
        }
        Queue::fake();
        $this->withoutMiddleware([\App\Http\Middleware\CheckLatestToken::class, \App\Http\Middleware\UpdateLastSeen::class]);
        // a real owner of a real room, asking for his own id: the route goes on to the room's salary (the `salary` attribute of the room)
        $owner = User::factory()->create();
        $this->roomOwnedBy($owner);
        \Laravel\Sanctum\Sanctum::actingAs($owner);

        $response = $this->postJson('/api/rooms/charge_dollar_for_owner', ['amount' => 1, 'id' => $owner->id], ['Idempotency-Key' => 'qa-' . uniqid()]);

        $this->assertSame(422, $response->getStatusCode(), (string) $response->getContent());
        $this->assertSame('Low Balance', $response->json('message'));
    }

    public function test_the_salary_of_a_room_is_zero_without_the_room_target_add_on(): void
    {
        $this->switchRoomTargetOff();
        $this->assertFalse(RoomEarningsRepository::present(), 'the add-on is switched off for this test');
        $owner = User::factory()->create();
        $room = \Modules\VoiceRooms\Entities\Room::find($this->roomOwnedBy($owner));

        $this->assertSame(0, $room->salary);
    }

    /** the charisma is the rooms' own now: entering a room with it on reads the rooms' store, with no add-on on the server */
    public function test_entering_a_room_with_the_charisma_on_answers_from_the_rooms_own_store(): void
    {
        Queue::fake();
        $this->fakeStreamEngine();
        $owner = User::factory()->create();
        $roomId = $this->roomOwnedBy($owner, ['charizma_status' => 1]);

        $response = $this->enterRoom($owner, $roomId);

        $this->assertNotSame(500, $response->getStatusCode(), (string) $response->getContent());
        $this->assertStringContainsString('"owner_charisma_total":0', (string) $response->getContent());
    }
}
