<?php

namespace Modules\Vip\Repositories;

use Modules\Vip\Entities\VipPrivilege;
use App\Domain\Repositories\AbstractRepository;
use Illuminate\Support\Collection;

class VipPrivilegeRepository extends AbstractRepository
{
    public function __construct()
    {
        parent::__construct(new VipPrivilege());
    }

    /**
     * Get the vip privileges of the registered kinds
     */
    public function all(): Collection
    {
        // only the kinds an installed feature registered: the row of a feature that is not installed is never sent
        return \Modules\Vip\Support\Privileges\PrivilegeKinds::query()->get();
    }

    /**
     * Find vip privilege by id
     */
    public function findById(int $id): ?VipPrivilege
    {
        return $this->model->find($id);
    }
}
