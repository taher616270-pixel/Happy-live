<?php

namespace Modules\PaymentGateways\Http\Controllers\Api;

use App\Helpers\Common;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\PaymentGateways\Exceptions\AgencyRequestRefused;
use Modules\PaymentGateways\Services\AgencyActivityService;

/** The home of the charging agency: the figures of a period, and the latest movements with their filters. */
class AgencyActivityController extends Controller
{
    public function __construct(private readonly AgencyActivityService $activity)
    {
    }

    public function stats(Request $request): JsonResponse
    {
        return $this->guarded(fn () => Common::apiResponse(1, '', $this->activity->stats($request->user(), self::text($request->query('period'), 'day'))));
    }

    public function index(Request $request): JsonResponse
    {
        return $this->guarded(fn () => Common::apiResponse(1, '', $this->activity->activity(
            $request->user(),
            self::text($request->query('type'), 'all'),
            self::text($request->query('status'), 'all'),
            is_string($request->query('cursor')) ? $request->query('cursor') : null,
        )));
    }

    /** a query value is text or the default: an array (period[]=x) was cast to a string and answered 500 */
    private static function text(mixed $value, string $default): string
    {
        return is_string($value) ? $value : $default;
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
