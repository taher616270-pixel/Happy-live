<?php

namespace Modules\VoiceRooms\Domain\Services;

use Modules\VoiceRooms\Domain\Repositories\RoomCategoryRepository;


class RoomCategoryService
{
    public function __construct(
        private readonly RoomCategoryRepository $roomCategoryRepository,
    ) {
    }

    public function getByType()
    {
        return $this->roomCategoryRepository->getTypeRoomCategory();
    }
}
