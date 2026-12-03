<?php

namespace Modules\Profile\Social\Http\Controllers;

use App\Helpers\Common;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Modules\Profile\Social\Http\Resources\UserVisitorResource;
use Modules\Profile\Social\Services\RelationsService;

/** The follow, friends and visitors endpoints (the paths and the answers are the ones the app has always called). */
class RelationsController extends Controller
{
    public function __construct(private readonly RelationsService $relations)
    {
    }

    /**
     * GET relations?type=1..5 lists the signed-in user's own people. With `user_id` of another person only type 1 (the people he follows) is
     * answered; his followers and his friends are his own to see (403), and so is every other type.
     *
     * Reading a list is the person LOOKING at it, and that clears the red dot of the list. `refresh=1` says the app reads it by itself (a push,
     * the pull down of the menu page): nobody looked, so the dot stays. Without it, or with refresh=0, the read is a look.
     */
    public function index(Request $request)
    {
        $me = $request->user();
        $of = $request->input('user_id');
        if (! $this->scalarInputs($request)) {
            return $this->notScalar();
        }
        if ($of === null || $of === '' || (string) $of === (string) $me->id) {
            return $this->relations->handleUserRelations($me, $request->type, $request->keywords ?? '', $request->boolean('refresh'));
        }
        if (! ctype_digit((string) $of)) {
            return Common::apiResponse(false, __('api_responses.validation_error'), ['user_id' => [__('The user id must be a number')]], 422);
        }
        if ((string) $request->type !== '1') {
            return Common::apiResponse(false, __('Only the person himself sees this list'), null, 403);
        }
        $target = User::query()->find((int) $of);
        if ($target === null) {
            return Common::apiResponse(false, __('user not found'), null, 404);
        }

        return Common::apiResponse(true, '', $this->relations->followingOf($target, $request->keywords ?? ''), 200);
    }

    public function follow(Request $request)
    {
        return $this->relations->followUser($request);
    }

    public function unFollow(Request $request)
    {
        return $this->relations->unFollowUser($request);
    }

    /** GET profile/visitors (`refresh=1`: the app reads the list by itself, so the red dot of the visitors stays; see index) */
    public function visitors(Request $request)
    {
        $of = $request->input('user_id');
        if (! $this->scalarInputs($request)) {
            return $this->notScalar();
        }
        if ($of !== null && $of !== '' && (string) $of !== (string) $request->user()->id) {
            return Common::apiResponse(false, __('Only the person himself sees this list'), null, 403);
        }
        [$profileVisitors, $vipsSenderImages, $vipsReceivedImages] = $this->relations->visitors($request->user(), $request->keywords ?? '', $request->boolean('refresh'));
        UserVisitorResource::initializeData($vipsReceivedImages, $vipsSenderImages);

        return Common::apiResponse(1, '', UserVisitorResource::collection($profileVisitors));
    }

    /** user_id, type and keywords are single values: an array (`user_id[]=1`) is a malformed request, not something to turn into text */
    private function scalarInputs(Request $request): bool
    {
        foreach (['user_id', 'type', 'keywords'] as $key) {
            if (is_array($request->input($key))) {
                return false;
            }
        }

        return true;
    }

    private function notScalar()
    {
        return Common::apiResponse(false, __('api_responses.validation_error'), ['user_id' => [__('The user id must be a number')]], 422);
    }
}
