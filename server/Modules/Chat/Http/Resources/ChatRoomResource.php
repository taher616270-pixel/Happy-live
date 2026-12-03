<?php

namespace Modules\Chat\Http\Resources;

use Modules\Chat\Entities\ChatMessage;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ChatRoomResource extends JsonResource
{

    public function toArray(Request $request)
    {

        if ($this->user_id !== $request->user()->id) {
            $user  = User::withTrashed()->find($this->user_id2);
            $user2 = User::withTrashed()->find($this->user_id);
        } else {
            $user  = User::withTrashed()->find($this->user_id);
            $user2 = User::withTrashed()->find($this->user_id2);
        }

        $total_undread_message = ChatMessage::where('chat_room_id', $this->id)->where('user_id', 'not Like', $user->id)->where('status', 'not Like', 'seen')->count();
        $hasColor = \App\Support\FeatureCalls::call('mall.has_in_pack', false, $user2?->id, 18, true);

        return [
            'user_id'             => @$user2->id,
            'name'                => $user2 ? \Modules\Chat\Support\ChatPeerName::of($user2) : null,
            'img'                 => \App\Support\Avatar::of($user2),
            'deleted_at'          => @$user2->deleted_at,
            'chat_id'             => $this->id,
            'unread_message'      => $total_undread_message,
            'colored_name'        => (fn($c) => is_string($c) ? $c : '')($hasColor ? \App\Support\FeatureCalls::call('vip.card', '', 'ware', $user2, ['type' => 18, 'item' => 'color', 'isLatest' => false]) : null),
            'last_message' => @new ChatMessageV2Resource(
                $this->messages
                    ->sortByDesc('id')
                    ->first(fn ($m) => ! \Modules\Chat\Support\DeletedMessages::hiddenFrom($m, (int) $request->user()->id))
            ),
            ];
    }
}
