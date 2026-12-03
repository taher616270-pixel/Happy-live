<?php

namespace Modules\PaymentGateways\Http\Controllers\Api;

use App\Helpers\Common;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\PaymentGateways\Entities\AgencyTopupRequest;
use Modules\PaymentGateways\Exceptions\AgencyRequestRefused;
use Modules\PaymentGateways\Services\AgencyTopupService;

/** The charging agent tops its balance up by a transfer the admin approves: the methods, their packages, the request with its receipt, and its state. */
class AgencyTopupController extends Controller
{
    public function __construct(private readonly AgencyTopupService $topup)
    {
    }

    public function methods(Request $request): JsonResponse
    {
        return $this->guarded(function () use ($request) {
            $this->topup->agencyOf($request->user());

            return Common::apiResponse(1, '', $this->topup->methods());
        });
    }

    public function products(Request $request, int $id): JsonResponse
    {
        return $this->guarded(function () use ($request, $id) {
            $this->topup->agencyOf($request->user());

            return Common::apiResponse(1, '', $this->topup->products($id));
        });
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'coin_id' => ['required', 'integer', 'min:1'],
            'receipt' => ['required', 'string', 'max:255'],
        ]);

        return $this->guarded(function () use ($request, $data) {
            $row = $this->topup->request($request->user(), (int) $data['coin_id'], (string) $data['receipt'], $request->header('Idempotency-Key'));

            return Common::apiResponse(1, __('paymentgateways::api_responses.agency_request_sent'), $this->row($row), 201);
        });
    }

    public function index(Request $request): JsonResponse
    {
        return $this->guarded(function () use ($request) {
            $rows = $this->topup->mine($request->user(), (int) $request->query('limit', 30));
            // the names of the methods in one read, not one per row
            $titles = \Modules\PaymentGateways\Entities\PaymentCoin::query()->whereIn('id', array_values(array_unique(array_map(fn ($r) => (int) $r->gateway_id, $rows))))->pluck('title', 'id');

            return Common::apiResponse(1, '', array_map(fn ($r) => $this->row($r, (string) ($titles[$r->gateway_id] ?? '')), $rows));
        });
    }

    /** @return array<string,mixed> what the agent may see of his request: never the admin's id */
    private function row(AgencyTopupRequest $r, ?string $method = null): array
    {
        return [
            'method' => $method ?? (string) \Modules\PaymentGateways\Entities\PaymentCoin::query()->whereKey($r->gateway_id)->value('title'),
            'id' => (int) $r->id,
            'coins' => (string) $r->coins,
            'usd' => bcadd((string) $r->usd, '0', 2),
            'discount_percent' => $r->discount_percent === null ? null : (string) $r->discount_percent,
            'usd_due' => bcadd((string) $r->usd_due, '0', 2),
            'status' => (string) $r->status,
            'reject_reason' => $r->reject_reason,
            'receipt' => $r->receipt_path,
            'receipt_url' => AgencyTopupService::receiptUrl((string) $r->receipt_path),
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
