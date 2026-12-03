<?php

namespace Modules\PaymentGateways\Repositories;

use App\Domain\Repositories\AbstractRepository;
use Modules\PaymentGateways\Entities\PaymentGateway;

class PaymentGatewayRepository extends AbstractRepository
{

    public function __construct()
    {
        parent::__construct(new PaymentGateway());
    }

    public function all()
    {
        return $this->model->get();
    }
}
