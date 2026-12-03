<?php

declare(strict_types=1);

namespace Modules\Live\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One live stream as the app reads it. The key is `stream_id` (the id the engine knows the broadcast by); nothing in it is named after
 * a room.
 *
 * @mixin \Modules\Live\Models\LiveStream
 */
final class StreamResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $owner = $this->owner;

        return [
            'stream_id' => (int) $this->id,
            'owner_id' => (int) $this->owner_id,
            'owner_name' => (string) ($owner?->name ?? ''),
            'owner_country_id' => $owner?->country_id !== null ? (int) $owner->country_id : null,
            'owner_image' => (string) (\App\Support\Avatar::of($owner) ?? ''),
            'title' => (string) $this->title,
            'cover' => (string) ($this->cover ?? ''),
            'intro' => (string) ($this->intro ?? ''),
            'status' => (int) $this->status,
            'is_live' => (bool) $this->is_live,
            'is_broadcasting' => (bool) $this->is_broadcasting,
            'viewers_total' => (int) $this->live_viewers_total,
            'session' => (int) $this->session,
            'diamonds' => (int) $this->diamonds,
            'diamonds_text' => numToString((int) $this->diamonds),
            'pin' => (bool) $this->pin,
            'hot' => (int) $this->hot,
            'comments_closed' => (bool) $this->is_comment_closed,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
