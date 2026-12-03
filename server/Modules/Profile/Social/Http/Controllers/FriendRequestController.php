<?php

namespace Modules\Profile\Social\Http\Controllers;

use App\Helpers\Common;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Modules\Profile\Social\Entities\FriendRequest;
use Modules\Profile\Social\Http\Resources\FriendRequestResource;
use Modules\Profile\Social\Services\FriendRequestService;

/**
 * The friend requests: send, accept, decline, cancel, the two lists (came to me / I sent), the unseen number and the state with one person.
 * Whoever acts on a request must be its receiver (accept, decline) or its sender (cancel); anything else is a 404.
 */
class FriendRequestController extends Controller
{
    private const REFUSALS = [
        'self' => ['cannot_request_self', 403],
        'blocked' => ['cannot_request_blocked', 403],
        'not_found' => ['request_not_found', 404],
        'friends' => ['already_friends', 409],
        'not_friends' => ['not_friends', 409],
    ];

    public function __construct(private readonly FriendRequestService $requests)
    {
    }

    public function index(Request $request)
    {
        $type = $request->query('type') === 'sent' ? 'sent' : 'received';
        $me = (int) $request->user()->id;

        $rows = FriendRequest::query()
            ->where('status', FriendRequest::PENDING)
            ->where($type === 'sent' ? 'sender_id' : 'receiver_id', $me)
            ->with($type === 'sent' ? 'receiver' : 'sender')
            ->latest('id')
            ->paginate(20);

        return Common::apiResponse(true, '', FriendRequestResource::collection($rows), 200);
    }

    public function unseen(Request $request)
    {
        return Common::apiResponse(true, '', ['count' => $this->requests->unseenCount((int) $request->user()->id)], 200);
    }

    public function seen(Request $request)
    {
        $this->requests->markSeen((int) $request->user()->id);

        return Common::apiResponse(true, __('profile::api_responses.done'), ['count' => 0], 200);
    }

    public function status(Request $request, int $userId)
    {
        return Common::apiResponse(true, '', $this->requests->relation((int) $request->user()->id, $userId), 200);
    }

    public function store(Request $request)
    {
        $data = $request->validate(['user_id' => ['required', 'integer']]);

        return $this->answer($this->requests->send($request->user(), (int) $data['user_id']), $request);
    }

    public function accept(Request $request, int $id)
    {
        return $this->answer($this->requests->accept($request->user(), $id), $request);
    }

    public function unfriend(Request $request, int $userId)
    {
        return $this->answer($this->requests->unfriend($request->user(), $userId), $request);
    }

    public function decline(Request $request, int $id)
    {
        return $this->answer($this->requests->decline($request->user(), $id), $request);
    }

    public function cancel(Request $request, int $id)
    {
        return $this->answer($this->requests->cancel($request->user(), $id), $request);
    }

    private function answer(array $result, Request $request)
    {
        if ($result['status'] === 'ok') {
            return Common::apiResponse(true, __('profile::api_responses.done'), ['state' => $result['state']], 200);
        }
        [$key, $code] = self::REFUSALS[$result['status']];

        return Common::apiResponse(false, __('profile::api_responses.' . $key), isset($result['state']) ? ['state' => $result['state']] : null, $code);
    }
}
