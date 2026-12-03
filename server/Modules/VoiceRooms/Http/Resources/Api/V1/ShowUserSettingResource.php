<?php

namespace Modules\VoiceRooms\Http\Resources\Api\V1;

use App\Support\EffectSwitches;
use Illuminate\Http\Resources\Json\JsonResource;

class ShowUserSettingResource extends JsonResource
{
    public function toArray($request)
    {
        // No settings row yet (new user / un-backfilled): default every effect ON.
        // Only an EXPLICIT 0 disables an effect. Defaulting a missing row to false
        // silently hid all gift animations and banners for those users.
        // The switches are the installed features' (EffectSwitches).
        $data = [
            'id'      => $this->resource === null ? null : $this->id,
            'user_id' => $this->resource === null ? null : $this->user_id,
        ];

        foreach (EffectSwitches::keys() as $key) {
            $data[$key] = $this->resource === null ? true : ((int) ($this->{$key} ?? 1)) !== 0;
        }

        return $data;
    }
}
