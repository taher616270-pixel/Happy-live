<?php

namespace Modules\Chat\Http\Resources;

use Illuminate\Http\Request;
use Modules\Chat\Entities\MessageAlbum;
use Modules\Chat\Entities\React;

class ChatMessageV2Resource extends ChatMessageResource
{
    public function toArray(Request $request)
    {
        $timeZone = $this->requestedTimeZone($request);
        $gone = \Modules\Chat\Support\DeletedMessages::goneFor($this->resource, $this->viewerId($request));
        $reacts = $gone ? collect() : React::where('chat_message_id', $this->id)->get();
        $albums = $gone ? collect() : MessageAlbum::where('chat_message_id', $this->id)->get();

        return [
            'replay' => $gone ? null : $this->replyPayload($request),
            'id' => $this->id,
            'user_id' => $this->user_id,
            'message' => $gone ? null : $this->message,
            'status' => \Modules\Chat\Support\ChatPrivacy::statusFor($this->resource, $this->viewerId($request)),
            'type' => $this->type,
            'forwarded' => (bool) $this->forwarded,
            'link_preview' => $gone ? null : \Modules\Chat\Support\LinkPreview\LinkPreviews::payload($this->link_preview),
            'duration' => $gone ? '' : ($this->duration ?? ''),
            'chat_room_id' => (int) $this->chat_room_id,
            'server_room_id' => (int) $this->chat_room_id,
            'sender_deleted'   => ($this->user_1_deleted && $this->user_2_deleted) ? true : false,
            'receiver_deleted' =>  ($this->user_1_deleted && $this->user_2_deleted) ? true : false,
            'reacts' => $reacts->count() > 0 ? ChatReactResource::collection($reacts) : null,
            'albums' => $albums->count() > 0 ? $this->albumsPayload($albums) : null,
            'created_at' => $this->create_at($timeZone, $this->created_at),
            "date_time" => $this->created_at,
        ];
    }
}
