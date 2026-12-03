<?php

namespace Modules\Chat\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Chat\Entities\ChatMessage;
use Modules\Chat\Entities\MessageAlbum;
use Modules\Chat\Entities\MessageReplay;
use Modules\Chat\Entities\React;
use Modules\Chat\Support\DeletedMessages;
use Modules\Chat\Traits\CreatedAtConvert;

class ChatMessageResource extends JsonResource
{
    use CreatedAtConvert;

    protected function requestedTimeZone(Request $request): string
    {
        $requested = $request->hasHeader('tz') ? $request->header()['tz'][0] : null;

        return in_array($requested, timezone_identifiers_list(), true) ? $requested : 'UTC';
    }

    protected function albumsPayload(iterable $albums): array
    {
        $payload = [];
        foreach ($albums as $album) {
            $payload[] = [
                'id'       => $album->id,
                'user_id'  => $album->user_id,
                'file'     => \Modules\Chat\Support\MediaUrl::of($album->file),
                'frame'    => \Modules\Chat\Support\MediaUrl::of($album->frame),
                'type'     => $album->type,
                'duration' => $this->duration ?? '',
            ];
        }

        return $payload;
    }

    public bool $forEveryone = false;

    public function forEveryone(): static
    {
        $this->forEveryone = true;

        return $this;
    }

    protected function viewerId(Request $request): ?int
    {
        return $this->forEveryone ? null : ($request->user()?->id !== null ? (int) $request->user()->id : null);
    }

    public function replyPayload(Request $request): ?array
    {
        $reply = MessageReplay::where('message_id', $this->id)->with('from_message', 'from_message.albums')->first();
        if (! $reply || ! $reply->from_message) {
            return null;
        }

        $data = $reply->from_message;
        if (DeletedMessages::goneFor($data, $this->viewerId($request))) {
            return [
                'message_id'      => $data->id,
                'message_user_id' => $data->user_id,
                'message'         => null,
                'message_type'    => $data->type,
                'duration'        => null,
                'message_albums'  => null,
            ];
        }

        return [
            'message_id'      => $data->id,
            'message_user_id' => $data->user_id,
            'message'         => $data->message,
            'message_type'    => $data->type,
            'duration'        => $data->duration,
            'message_albums'  => $data->albums->count() > 0
                ? $data->albums->map(fn ($item) => [
                    'id'      => $item->id,
                    'user_id' => $item->user_id,
                    'file'    => \Modules\Chat\Support\MediaUrl::of($item->file),
                    'type'    => $item->type,
                    'frame'   => \Modules\Chat\Support\MediaUrl::of($item->frame),
                ])
                : null,
        ];
    }

    public function toArray(Request $request)
    {
        $timeZone = $this->requestedTimeZone($request);
        $gone = DeletedMessages::goneFor($this->resource, $this->viewerId($request));
        $reacts = $gone ? collect() : React::where('chat_message_id', $this->id)->get();
        $albums = $gone ? collect() : MessageAlbum::where('chat_message_id', $this->id)->get();

        return [
            'replay' => $gone ? null : $this->replyPayload($request),
            'id' => $this->id,
            'server_seq' => $this->server_seq !== null ? (int) $this->server_seq : null,
            'client_key' => $this->client_key,
            'user_id' => $this->user_id,
            'user' => [
                'user_id'        => $this->user_id,
                'name'           => $this->user ? \App\Support\Identity\UserName::of($this->user) : null,
                'user_image'     => \App\Support\Avatar::of($this->user),
                'has_color_name' => $this->user ? \App\Support\FeatureCalls::call('mall.has_in_pack', false, $this->user->id, 18, true) : false,
            ],
            'message' => $gone ? null : $this->message,
            'status' => \Modules\Chat\Support\ChatPrivacy::statusFor($this->resource, $this->viewerId($request)),
            'type' => $this->type,
            'forwarded' => (bool) $this->forwarded,
            'edited_at' => $gone ? null : optional($this->edited_at)->toIso8601String(),
            'link_preview' => $gone ? null : \Modules\Chat\Support\LinkPreview\LinkPreviews::payload($this->link_preview),
            'duration' => $gone ? '' : ($this->duration ?? ''),
            'chat_room_id' => (int) $this->chat_room_id,
            'server_room_id' => (int) $this->chat_room_id,
            'is_group' => $this->relationLoaded('room')
                ? ($this->room->user_id2 === null)
                : false,
            'sender_deleted' => $this->user_1_deleted ? true : false,
            'receiver_deleted' => $this->user_2_deleted ? true : false,
            'reacts' => $reacts->count() > 0 ? ChatReactResource::collection($reacts) : null,
            'albums' => $albums->count() > 0 ? $this->albumsPayload($albums) : null,
            'created_at' => $this->create_at($timeZone, $this->created_at),
            "date_time" => $this->created_at,
        ];
    }
}
