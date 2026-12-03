<?php

namespace Modules\Emoji\Http\Resources;

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use JsonSerializable;
use App\Support\LocalizedText;

class EmojiResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param Request $request
     * @return array|Arrayable|JsonSerializable
     */
    public function toArray($request)
    {
        $name = LocalizedText::of($this->resource, 'name');
        return [
            "id" => $this->id,
            "pid" => $this->pid,
            "name" => $name,
            "emoji" => $this->emoji,
            "t_length" => $this->t_length ?? 0,
            "sort" => $this->sort,
            'type' => $this->image_type ?? 'svga',

        ];
    }
}
