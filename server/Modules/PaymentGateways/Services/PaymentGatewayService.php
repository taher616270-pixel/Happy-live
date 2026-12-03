<?php

namespace Modules\PaymentGateways\Services;

use Modules\PaymentGateways\Repositories\PaymentGatewayRepository;


class PaymentGatewayService
{
    public function __construct(
        private readonly PaymentGatewayRepository $paymentGatewayRepository,
    ) {
    }

    public function index()
    {
        return $this->paymentGatewayRepository->all();
    }
}