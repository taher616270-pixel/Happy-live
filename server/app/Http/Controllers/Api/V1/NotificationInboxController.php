<?php

namespace App\Http\Controllers\Api\V1;

use App\Helpers\Common;
use App\Http\Controllers\Controller;
use App\Support\OfficialMessageInbox;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * What the user does with the notifications of his inbox (GET community/notifications lists them):
 *   POST community/notifications/{id}/read   he read it
 *   POST community/notifications/{id}/open   he opened it (tapped the push or the item): also counts as read; the panel counts these
 *   POST community/notifications/read_all    every unread one (optional `type` 0|1 narrows it to one tab)
 * A notification the user cannot see answers 404 and writes nothing. Repeating a call changes nothing (the first time stays).
 */
class NotificationInboxController extends Controller
{
    public function read(Request $request, int $id): JsonResponse
    {
        return $this->mark($request, $id, false);
    }

    public function open(Request $request, int $id): JsonResponse
    {
        return $this->mark($request, $id, true);
    }

    public function readAll(Request $request): JsonResponse
    {
        $data = $request->validate(['type' => 'nullable|integer|in:0,1']);

        $count = OfficialMessageInbox::markAllRead((int) $request->user()->id, isset($data['type']) ? (int) $data['type'] : null);

        return Common::apiResponse(1, '', ['marked' => $count]);
    }

    private function mark(Request $request, int $id, bool $opened): JsonResponse
    {
        if (! OfficialMessageInbox::mark((int) $request->user()->id, $id, $opened)) {
            return Common::apiResponse(0, __('api_responses.not_found'), null, 404);
        }

        return Common::apiResponse(1, '', ['id' => $id, 'is_read' => true, 'is_opened' => $opened]);
    }
}
