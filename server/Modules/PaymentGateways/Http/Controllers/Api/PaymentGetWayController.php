<?php

namespace Modules\PaymentGateways\Http\Controllers\Api;

use App\Helpers\Common;
use App\Http\Controllers\Controller;
use Modules\PaymentGateways\Services\PaymentGatewayService;
use Modules\PaymentGateways\Http\Resources\PaymentResource;

class PaymentGetWayController extends Controller
{
    public function __construct(private PaymentGatewayService $paymentGatewayService) {}
    public function index()
    {
        $data = $this->paymentGatewayService->index();
        return Common::apiResponse(1, '', PaymentResource::collection($data), 200);
    }
}
