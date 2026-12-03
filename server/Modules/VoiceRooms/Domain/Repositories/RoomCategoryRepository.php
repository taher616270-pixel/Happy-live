<?php

namespace Modules\VoiceRooms\Domain\Repositories;

use Modules\VoiceRooms\Entities\RoomCategory;
use App\Domain\Repositories\AbstractRepository;

class RoomCategoryRepository extends AbstractRepository
{

  
    /**
     * @param Model $model
     */
    public function __construct()
    {
        parent::__construct(new RoomCategory());
    }

    public function getTypeRoomCategory()
    {
        // Enabled only: rooms/create and rooms/{owner}/edit refuse a disabled
        // type, so offering one in the picker is offering a create that fails.
        return $this->model->query()->whereHas('parent')->where('enable', 1)->select('id', 'name', 'img', 'name_en')->get();
    }
}
