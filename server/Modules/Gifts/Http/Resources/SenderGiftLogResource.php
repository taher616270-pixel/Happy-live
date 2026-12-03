<?php

namespace Modules\Gifts\Http\Resources;
use App\Helpers\StorageHelper;

use App\Helpers\Common;
use Illuminate\Http\Resources\Json\JsonResource;

class SenderGiftLogResource extends JsonResource
{

    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
        $hasColor = \App\Support\FeatureCalls::call('mall.has_in_pack', false, @$this->sender->id, 18, true);
        $data = [
            'id' => @$this->sender->id ?? 0, // both
            'uid' => @$this->sender->uid ?? '', // both
            'name' => @$this->sender->name ?: '', // both
            'image' => \App\Support\Avatar::of($this->sender) ?? '',
            ...\App\Support\UserIdFields::fields($this->sender),
            'exp'   => $this->exp ?? '',
            'level' => \App\Support\FeatureCalls::call('levels.card', ['receiver_img' => '', 'sender_img' => ''], 'mini', @$this->sender->id),
            'colored_name' => (fn($c) => is_string($c) ? $c : '')($hasColor ? \App\Support\FeatureCalls::call('vip.card', '', 'ware', @$this->sender->id, ['type' => 18, 'item' => 'color', 'isLatest' => false]) : null),


        ];

        return $data;
    }
}
