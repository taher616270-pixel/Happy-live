<?php

namespace Modules\AgencyApp\Repositories;

use Modules\AgencyApp\Entities\AdditionalInfo;
use App\Domain\Repositories\AbstractRepository;

class AdditionalInfoRepository extends AbstractRepository
{
    public function __construct()
    {
        parent::__construct(new AdditionalInfo());
    }

    public function findByAgencyId($agencyId)
    {
        return $this->model->where('agency_id', $agencyId)->first();
    }
}
