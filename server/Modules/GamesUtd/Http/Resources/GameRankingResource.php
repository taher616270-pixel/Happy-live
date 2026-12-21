<?php

namespace Modules\GamesUtd\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class GameRankingResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {

        return [
            'id' => $this->id,
            // No `coins`: this answer is cached for everyone.
            'user'      => [
                'id'      => $this->user?->id ?? 0,
                'uid'    => $this->user?->uid ?? 0,
                'name'    => $this->user?->name ?? '',
                'image'   => \App\Support\Avatar::of($this->user) ?? '',
            ]

        ];
    }
}
