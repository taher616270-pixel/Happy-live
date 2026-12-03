<?php

namespace Modules\PaymentGateways\Http\Controllers\Api;

use App\Helpers\Common;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\PaymentGateways\Entities\AgencyWithdrawRequest;
use Modules\PaymentGateways\Exceptions\AgencyRequestRefused;
use Modules\PaymentGateways\Services\AgencyWithdrawService;

/** The charging agent takes coins out of its balance: what it can ask for, the methods, the quote, the request, and its state. */
class AgencyWithdrawController extends Controller
{
    public function __construct(private readonly AgencyWithdrawService $withdraw)
    {
    }

    public function overview(Request $request): JsonResponse
    {
        return $this->guarded(fn () => Common::apiResponse(1, '', $this->withdraw->overview($request->user())));
    }

    public function methods(Request $request): JsonResponse
    {
        return $this->guarded(function () use ($request) {
            $this->withdraw->overview($request->user());

            return Common::apiResponse(1, '', $this->withdraw->methods());
        });
    }

    public function quote(Request $request): JsonResponse
    {
        $data = $request->validate(['coins' => ['required'], 'method_id' => ['required', 'integer', 'min:1']]);

        return $this->guarded(fn () => Common::apiResponse(1, '', $this->withdraw->quote($request->user(), $data['coins'], (int) $data['method_id'])));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'coins' => ['required'],
            'method_id' => ['required', 'integer', 'min:1'],
            'fields' => ['nullable', 'array', 'max:20'],
            'expected_net' => ['nullable', 'string', 'max:30'],
        ]);

        return $this->guarded(function () use ($request, $data) {
            $row = $this->withdraw->request($request->user(), $data['coins'], (int) $data['method_id'], (array) ($data['fields'] ?? []), $data['expected_net'] ?? null, $request->header('Idempotency-Key'));

            return Common::apiResponse(1, __('paymentgateways::api_responses.agency_request_sent'), $this->row($row), 201);
        });
    }

    public function index(Request $request): JsonResponse
    {
        return $this->guarded(fn () => Common::apiResponse(1, '', array_map(fn ($r) => $this->row($r), $this->withdraw->mine($request->user(), (int) $request->query('limit', 30)))));
    }

    /** @return array<string,mixed> what the agent may see of his request */
    private function row(AgencyWithdrawRequest $r): array
    {
        return [
            'id' => (int) $r->id,
            'method' => (string) $r->method_name,
            'coins' => (string) $r->coins,
            'usd' => bcadd((string) $r->usd, '0', 2),
            'fee' => bcadd((string) $r->fee, '0', 2),
            'net' => bcadd((string) $r->net, '0', 2),
            'status' => (string) $r->status,
            'reject_reason' => $r->reject_reason,
            'created_at' => optional($r->created_at)->toIso8601String(),
            'decided_at' => optional($r->decided_at)->toIso8601String(),
        ];
    }

    private function guarded(\Closure $run): JsonResponse
    {
        try {
            return $run();
        } catch (AgencyRequestRefused $e) {
            return Common::apiResponse(0, $e->getMessage(), null, $e->status);
        }
    }
}
