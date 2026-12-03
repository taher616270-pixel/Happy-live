<?php

namespace Modules\VoiceRooms\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use App\Support\LocalizedText;

class RoomCountriesResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $row = [
            'id'   => $this->id,
            'name' => LocalizedText::of($this->resource, 'name'),
            'flag' => $this->flag
        ];

        if (isset($this->rooms_count)) {
            $row['country_id'] = (int) $this->id;
            $row['rooms_count'] = (int) $this->rooms_count;
            $row['iso'] = $this->iso;
            $row['active_rooms'] = (int) $this->rooms_count;
        }

        return $row;
    }
}
