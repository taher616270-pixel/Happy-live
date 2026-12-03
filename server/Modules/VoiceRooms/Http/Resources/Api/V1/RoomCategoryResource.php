<?php

namespace Modules\VoiceRooms\Http\Resources\Api\V1;
use App\Helpers\StorageHelper;

use Carbon\Carbon;
use Illuminate\Http\Resources\Json\JsonResource;
use App\Support\LocalizedText;

class RoomCategoryResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
        $name = LocalizedText::of($this->resource, 'name');
        return [
            'id' => $this->id,
            'name' => $name,
            'img' => $this->img
        ];
    }
}
