<?php

namespace Modules\AgencyApp\Repositories;

use Modules\AgencyApp\Entities\TimeLog;
use App\Domain\Repositories\AbstractRepository;

class TimeLogRepository extends AbstractRepository
{

    public function __construct()
    {
        parent::__construct(new TimeLog());
    }

    public function deleteAth($ownerRoomId, $userId = 0)
    {
        return $this->model->where(array('uid' => $ownerRoomId, 'user_id' => $userId))->delete();
    }
}
