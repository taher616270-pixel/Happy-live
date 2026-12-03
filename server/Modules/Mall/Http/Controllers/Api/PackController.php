<?php

namespace Modules\Mall\Http\Controllers\Api;

use Modules\Mall\Services\PackService;
use App\Helpers\Common;
use App\Http\Controllers\Controller;
use Modules\Mall\Models\Pack;
use Modules\Mall\Http\Resources\Api\V1\MyPacksVipResource;
use App\Http\Resources\Api\V1\UserResource;
use Modules\Mall\Http\Resources\Api\V2\MyPacksResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Mall\Services\PackSender;

/** The bag's routes: what the user owns, wears, takes off and hands over. */
class PackController extends Controller
{
    public function __construct(private PackService $packService)
    {
    }

    public function my_pack(Request $request)
    {
        if (! in_array((int) $request->type, PackService::bagTypes(), true)) {
            return Common::apiResponse(0, 'type not supported', null, 422);
        }
        try {
            $data = $this->packService->userPack($request);
        } catch (\Exception $exception) {
            $message = $this->packFailureMessage($exception, 'PackController: request failed');
            return Common::apiResponse(0, $message, null, 400);
        }
        if ($request->type == 22) return Common::apiResponse(1, '', MyPacksVipResource::collection($data));

        return Common::apiResponse(1, '', MyPacksResource::collection($data));
    }

    public function usePackItem(Request $request)
    {
        $user    = $request->user();
        $itemId = $request->item_id;
        if (!$itemId) return Common::apiResponse(0, 'missing params');

        try {
            $data = $this->packService->usedPack($user, $itemId);
        } catch (\Exception $exception) {
            $message = $this->packFailureMessage($exception, 'PackController: request failed');
            return Common::apiResponse(0, $message, null, 400);
        }
        return Common::apiResponse(1, 'success', $data);
    }

    /**
     * The slots a user can take something off: the dress slots 1..3 (users.dress_1..dress_3) and
     * 28 - the profile frame, which the bag's profile-frame tab sends - and 12, the wabble (#632). Both have no dress column (nothing is
     * cleared, only the pack is switched off) and needs the pack id: there is nothing to take off without one.
     * Anything else is a 422.
     */
    private function takeOffInput(Request $request): array|JsonResponse
    {
        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'type' => ['required', 'integer', 'in:1,2,3,12,28'],
            'item_id' => [in_array((int) $request->input('type'), [12, 28], true) ? 'required' : 'nullable', 'integer', 'min:1'],
        ]);

        if ($validator->fails()) {
            return Common::apiResponse(0, 'type invalid', null, 422);
        }

        return [(int) $request->input('type'), $request->filled('item_id') ? (int) $request->input('item_id') : null];
    }

    public function takeOff(Request $request)
    {
        $user = $request->user();
        $input = $this->takeOffInput($request);
        if ($input instanceof JsonResponse) return $input;
        [$type, $item] = $input;

        if (! $this->packService->updateDress($user, $type, $item)) {
            return Common::apiResponse(0, 'Item not found', null, 404);
        }

        return Common::apiResponse(1, 'success', new UserResource($user));
    }

    /** Hand an unused pack over to another user (POST send_pack). */
    public function sendPack(Request $request)
    {
        return app(PackSender::class)->send($request->user(), $request);
    }

    /**
     * #380: PackService's own refusals are all a bare \Exception with a
     * fixed, safe message. Anything else (a QueryException, ...) is internal.
     */
    private function packFailureMessage(\Throwable $e, string $operation): string
    {
        if (get_class($e) === \Exception::class) {
            return $e->getMessage();
        }

        \Log::error($operation, [
            'class' => get_class($e),
            'error' => $e->getMessage(),
        ]);

        return __('api_responses.something_went_wrong');
    }
}
