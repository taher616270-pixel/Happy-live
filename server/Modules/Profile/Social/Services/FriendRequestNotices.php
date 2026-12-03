<?php

namespace Modules\Profile\Social\Services;

use App\Models\Language;
use App\Models\OfficialMessage;
use App\Models\OfficialMessageRead;
use App\Models\User;
use App\Services\UserCounterServices;
use Modules\Profile\Social\Entities\FriendRequest;

/**
 * The bell's row of a friend request (kind profile.friend_request, with the request id in its data) follows the request: while it waits the row
 * carries Accept and Decline, and as soon as it is answered, taken back or ended by a block the row says so, from whichever place it was done.
 *
 *  - accepted: the row becomes "You and X are now friends" (kind profile.friend_request_accepted, a tap opens his profile); no buttons;
 *  - declined, cancelled, blocked: the row is removed, nothing is left to answer.
 *
 * The buttons are drawn from `data.request_id`, so a settled row loses it: an app of any version stops drawing them. The receiver's open bell is told
 * through the realtime `official-messages` event (settled=true, the row's id), so he reloads it.
 */
class FriendRequestNotices
{
    public const KIND = 'profile.friend_request';
    public const ACCEPTED_KIND = 'profile.friend_request_accepted';

    /** the request was accepted: its row in the receiver's bell says they are friends now */
    public function accepted(FriendRequest $request): void
    {
        foreach ($this->rowsOf($request) as $row) {
            $this->friendsNow($row, (int) $request->sender_id);
        }
    }

    private function friendsNow(OfficialMessage $row, int $senderId): void
    {
        $receiver = User::query()->find($row->user_id);
        if (! $receiver) {
            return;
        }
        $data = is_array($row->data) ? $row->data : [];
        unset($data['request_id']);
        $row->update([
            'kind' => self::ACCEPTED_KIND,
            'content' => __('profile::notices.friends_now', ['name' => User::query()->whereKey($senderId)->value('name') ?? ''], Language::resolve($receiver->lan)),
            'data' => $data,
        ]);
        $this->tell($receiver, (int) $row->id, 'updated');
    }

    /** the request is over without a friendship (declined, taken back, a block between the two): its row leaves the receiver's bell */
    public function gone(FriendRequest $request): void
    {
        foreach ($this->rowsOf($request) as $row) {
            $receiver = User::query()->find($row->user_id);
            $id = (int) $row->id;
            OfficialMessageRead::query()->where('official_message_id', $id)->delete();
            $row->delete();
            if ($receiver) {
                $this->tell($receiver, $id, 'removed');
            }
        }
    }

    /** @return \Illuminate\Database\Eloquent\Collection<int, OfficialMessage> the waiting rows of this request (one per send) */
    private function rowsOf(FriendRequest $request)
    {
        return OfficialMessage::query()
            ->where('user_id', $request->receiver_id)
            ->where('kind', self::KIND)
            ->where('data->request_id', (int) $request->id)
            ->get();
    }

    private function tell(User $receiver, int $messageId, string $what): void
    {
        (new UserCounterServices())->eventUser($receiver, 'official-messages', 0, [$what => true, 'settled' => true, 'official_message_id' => $messageId]);
    }
}
