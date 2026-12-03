<?php

namespace Modules\VoiceRooms\Tests\Feature\Pk;

use Modules\RoomPk\Domain\Repositories\PkRepository;
use Modules\VoiceRooms\Domain\Repositories\RoomRepository;
use Modules\VoiceRooms\Domain\Services\MicService;
use Modules\RoomPk\Domain\Services\PkService;
use Modules\VoiceRooms\Entities\Room;
use Modules\VoiceRooms\Entities\RoomVisitor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Tests\TestCase;

/**
 * pks.mics used to be written from `$room->microphone` in
 * PkService::create() and MicService::updateMicAndPK() — the ACCESSOR
 * (Room::getMicrophoneAttribute()), which shadows the raw column with the
 * room_microphones relation and returns '' unconditionally whenever that
 * relation is not eager-loaded (it never is on either path). Every PK's
 * mics snapshot was written as an empty string. Fixed to
 * `$room->getRawOriginal('microphone')`, the only way to reach what
 * MicService::changeMicStatus() actually wrote.
 *
 * A third site with the same bug, RoomController::createPK(), got the same
 * one-line fix at the time — that controller method has since been removed
 * entirely (confirmed dead code, never wired to any route, across four
 * independent tools including 29 historical route-table snapshots). Both
 * remaining write sites are covered directly below.
 */
class PkMicsSnapshotReadsRawMicrophoneColumnTest extends TestCase
{
    use DatabaseTransactions;

    private function roomWithOccupant(int $ownerId, int $guestId): Room
    {
        $room = Room::query()->create([
            'uid' => $ownerId,
            'numid' => random_int(1000000, 9999999),
            'room_name' => 'room-' . uniqid(),
            'type' => 'live',
            'mode' => 3,
            'microphone' => "{$ownerId},{$guestId},0,0,0,0,0,0,0",
        ]);

        RoomVisitor::query()->create(['room_id' => $room->id, 'user_id' => $ownerId]);

        return $room;
    }

    public function test_pk_service_create_snapshots_the_real_occupied_seats(): void
    {
        $ownerId = random_int(950000, 959999);
        $guestId = random_int(960000, 969999);
        $room = $this->roomWithOccupant($ownerId, $guestId);

        $request = new Request(['room_id' => $room->id, 'minutes' => 5]);

        [$pk] = (new PkService(new PkRepository(), new RoomRepository()))->create($request, $ownerId);

        $this->assertNotSame('', $pk->mics, 'pks.mics must not be the accessor\'s always-empty string');
        $this->assertSame("{$ownerId},{$guestId},0,0,0,0,0,0,0", $pk->mics);
    }

    public function test_mic_service_update_mic_and_pk_snapshots_the_real_occupied_seats(): void
    {
        $ownerId = random_int(970000, 979999);
        $guestId = random_int(980000, 989999);
        $room = $this->roomWithOccupant($ownerId, $guestId);

        $pk = (new PkRepository())->create([
            'room_id' => $room->id,
            'status' => 1,
            'start_at' => now()->subMinute(),
            'end_at' => now()->addMinutes(5),
        ]);

        app(MicService::class)->updateMicAndPK($room, $room->getRawOriginal('microphone'));

        $pk->refresh();

        $this->assertNotSame('', $pk->mics, 'pks.mics must not be the accessor\'s always-empty string');
        $this->assertSame("{$ownerId},{$guestId},0,0,0,0,0,0,0", $pk->mics);
    }
}
