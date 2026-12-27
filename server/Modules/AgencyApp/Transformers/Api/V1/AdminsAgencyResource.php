<?php

namespace Modules\AgencyApp\Transformers\Api\V1;

use Illuminate\Http\Resources\Json\JsonResource;

class AdminsAgencyResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */




    public function toArray($request)
    {
        $hasColor = $this->user instanceof \App\Models\User ? (bool) \App\Support\UserPayload::value($this, 'bag_color_name', $this->user, false) : false;

        return [
            'id' => $this->user?->id ?? 0,
            'name' => $this->user?->name ?? '',
            'uid' => $this->user?->uid ?? '',
            'image' => \App\Support\Avatar::of($this->user) ?? '',
            'exp'   => '0',
            ...\App\Support\UserIdFields::fields($this->user),
            'colored_name' => (fn($c) => is_string($c) ? $c : '')($hasColor ? \App\Support\FeatureCalls::call('vip.card', '', 'ware', $this->user?->id, ['type' => 18, 'item' => 'color', 'isLatest' => false]) : null),

        ];
    }
}
