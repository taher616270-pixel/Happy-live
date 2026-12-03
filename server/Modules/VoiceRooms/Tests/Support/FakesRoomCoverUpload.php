<?php

namespace Modules\VoiceRooms\Tests\Support;

use Illuminate\Http\UploadedFile;

/**
 * Room_cover became required at
 * api/rooms/create (previously nullable). Every existing test that posts to
 * that route and expects to get PAST validation — to exercise the room-type,
 * paid-room-charge, mass-assignment, room-mode or YouTube-status logic
 * underneath it — needs a real file in the payload now, or it 422s on the
 * new required rule before any of that logic ever runs. This trait is the
 * one fake file every one of those tests now attaches; it carries no
 * assertions of its own; the tests that DO assert on the missing-cover
 * refusal itself live in RoomCreateRequiresCoverTest.
 */
trait FakesRoomCoverUpload
{
    protected function fakeRoomCover(): UploadedFile
    {
        return UploadedFile::fake()->image('qa-room-cover.png');
    }
}
