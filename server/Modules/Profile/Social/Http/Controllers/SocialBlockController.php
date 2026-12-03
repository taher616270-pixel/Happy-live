<?php

namespace Modules\Profile\Social\Http\Controllers;

use App\Helpers\Common;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\UserResource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Profile\Social\Services\SocialBlockService;

/** The social feature's own block list: relations/blocked, block, unblock, blocked/check/{userId}. */
class SocialBlockController extends Controller
{
    public function __construct(private readonly SocialBlockService $blocks)
    {
    }

    public function index(Request $request)
    {
        return Common::apiResponse(1, '', UserResource::collection($this->blocks->blockedBy((int) $request->user()->id)), 200);
    }

    public function add(Request $request)
    {
        if (! $request->user_id) {
            return Common::apiResponse(0, __('api_responses.missing_params'), null, 422);
        }
        $me = $request->user();

        try {
            $this->blocks->add((int) $me->id, (int) $request->user_id);

            return Common::apiResponse(1, __('profile::api_responses.done'), UserResource::collection($this->blocks->blockedBy((int) $me->id)), 200);
        } catch (\Exception $exception) {
            return Common::apiResponse(0, __('profile::api_responses.failed'), null, 400);
        }
    }

    public function remove(Request $request)
    {
        if (! $request->user_id) {
            return Common::apiResponse(0, __('api_responses.missing_params'), null, 422);
        }
        $me = $request->user();

        $this->blocks->remove((int) $me->id, (int) $request->user_id);

        return Common::apiResponse(1, __('profile::api_responses.done'), UserResource::collection($this->blocks->blockedBy((int) $me->id)), 200);
    }

    public function check(int $userId)
    {
        return Common::apiResponse(true, 'success', ['is_blocked' => $this->blocks->exists((int) Auth::id(), $userId)]);
    }
}
