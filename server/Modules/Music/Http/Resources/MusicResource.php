<?php

namespace Modules\Music\Http\Resources;

use App\Helpers\Common;
use Illuminate\Http\Resources\Json\JsonResource;

class MusicResource extends JsonResource
{
    public function toArray($request)
    {
        $url = $this->url;
        $parts = explode('/', $url);
        $lastPart = end($parts);
        return [
            'id' => $this->id,
            // Stored display title when available; legacy rows (uploaded
            // before the name column) fall back to the storage filename.
            'name' => $this->name ?: $lastPart,
            'url' => $this->url,
            // Every signed-in user can read this list, so the uploader is shown by
            // an allow-list. The whole User row carries phone, email, tokens and
            // balances (security audit 2026-10-11, item 7).
            'user' => $this->relationLoaded('user') && $this->user ? [
                'id' => $this->user->id,
                'name' => $this->user->name,
                'uid' => $this->user->uid,
            ] : null,
        ];
    }
}
