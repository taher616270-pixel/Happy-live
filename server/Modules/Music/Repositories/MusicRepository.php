<?php

namespace Modules\Music\Repositories;

use App\Domain\Repositories\AbstractRepository;
use Modules\Music\Entities\Music;

class MusicRepository extends AbstractRepository
{

    public function __construct()
    {
        parent::__construct(new Music());
    }


    public function all()
    {
        return $this->model->with(['user'])->get();
    }

    public function getByUser($userId)
    {
        return $this->model->where('user_id', $userId)->get();
    }

    public function deleteByUser($userId,$musicId)
    {
        $music = $this->model->where('id', $musicId)->where('user_id', $userId)->firstOrFail();
        $music->delete();

        return true;
    }
}
