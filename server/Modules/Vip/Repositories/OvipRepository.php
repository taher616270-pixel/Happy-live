<?php

namespace Modules\Vip\Repositories;

use Modules\Vip\Entities\OVip;
use App\Domain\Repositories\AbstractRepository;
use Illuminate\Support\Collection;

/**
 * @template TModel of \Illuminate\Database\Eloquent\Model
 */
class OvipRepository extends AbstractRepository
{
    public function __construct()
    {
        parent::__construct(new OVip());
    }

    /**
     * Get list of all OVips with basic fields
     */
    public function getOvip(): Collection
    {
        return $this->model
            ->newQuery()
            ->select('id', 'name', 'level', 'img', 'background_img')
            ->get();
    }

    /**
     * Get OVips sorted by level with privileges relationship
     */
    public function getBySortLevel(): Collection
    {
        return $this->model
            ->newQuery()
            ->with('privilegs')
            ->orderBy('level')
            ->get();
    }

    /**
     * Find Ovip by ID with privileges
     */
    public function findById(int $id)
    {
        return $this->model->newQuery()->find($id);
    }
}
