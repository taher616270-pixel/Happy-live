<?php

namespace Modules\Profile\Social\Repositories;

use App\Domain\Repositories\AbstractRepository;
use Modules\Profile\Social\Entities\ProfileVisitor;

class ProfileVisitorRepository extends AbstractRepository
{
    public function __construct()
    {
        parent::__construct(new ProfileVisitor());
    }

    public function countBetween($userIds, $from, $to)
    {
        return $this->model->query()->whereIn('user_id', $userIds)
            ->whereBetween('created_at', [$from, $to])->count();
    }
}
