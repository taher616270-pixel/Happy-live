<?php

namespace Modules\Chat\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Chat\Entities\MessageAlbum;
use Modules\Chat\Entities\React;

class SyncMessageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $gone = $this->isGoneForViewer($request);

        return [
            'id'             => (int) $this->id,
            'room_id'        => (int) $this->chat_room_id,
            'server_seq'     => $this->server_seq !== null ? (int) $this->server_seq : null,
            'client_key'    => $this->client_key,
            'sender_id'      => $this->user_id !== null ? (int) $this->user_id : null,
            'sender_name'    => $this->relationLoaded('user') && $this->user ? \App\Support\Identity\UserName::of($this->user) : null,
            'kind'           => $this->kind ?? 'user',
            'system_event'   => $this->system_event,
            'system_meta'    => $this->system_meta,
            'type'           => $this->type,
            'forwarded'      => (bool) $this->forwarded,
            'link_preview'   => $gone ? null : \Modules\Chat\Support\LinkPreview\LinkPreviews::payload($this->link_preview),
            'message'        => $gone ? null : $this->message,
            'duration'       => $gone ? '' : ($this->duration ?? ''),
            'status'         => \Modules\Chat\Support\ChatPrivacy::statusFor($this->resource, $request->user()?->id !== null ? (int) $request->user()->id : null),
            'sender_deleted'   => (bool) $this->user_1_deleted,
            'receiver_deleted' => (bool) $this->user_2_deleted,
            'reacts'         => $gone ? null : $this->mapReacts(),
            'albums'         => $gone ? null : $this->mapAlbums(),
            'replay'         => $gone ? null : (new ChatMessageResource($this->resource))->replyPayload($request),
            'created_at'     => optional($this->created_at)->toIso8601String(),
            'updated_at'     => optional($this->updated_at)->toIso8601String(),
            'edited_at'      => $gone ? null : optional($this->edited_at)->toIso8601String(),
        ];
    }

    private function isGoneForViewer(Request $request): bool
    {
        return \Modules\Chat\Support\DeletedMessages::goneFor($this->resource, $request->user()?->id);
    }

    private function mapReacts(): ?array
    {
        $reacts = $this->relationLoaded('reacts')
            ? $this->reacts
            : React::where('chat_message_id', $this->id)->get();

        if ($reacts->isEmpty()) {
            return null;
        }

        return $reacts->map(fn ($react) => [
            'id'      => (int) $react->id,
            'user_id' => (int) $react->user_id,
            'react'   => $react->react,
        ])->all();
    }

    private function mapAlbums(): ?array
    {
        $albums = $this->relationLoaded('albums')
            ? $this->albums
            : MessageAlbum::where('chat_message_id', $this->id)->get();

        if ($albums->isEmpty()) {
            return null;
        }

        return $albums->map(fn ($album) => [
            'id'       => (int) $album->id,
            'user_id'  => (int) $album->user_id,
            'file'     => \Modules\Chat\Support\MediaUrl::of($album->file),
            'frame'    => \Modules\Chat\Support\MediaUrl::of($album->frame),
            'type'     => $album->type,
            'duration' => $this->duration ?? '',
        ])->all();
    }
}
