<?php

namespace Modules\Gifts\Http\Resources;
use App\Helpers\StorageHelper;

use App\Helpers\Common;
use Illuminate\Http\Resources\Json\JsonResource;

class ReceiverGiftLogForKickedResource extends JsonResource
{

    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
        $hasColor = \App\Support\FeatureCalls::call('mall.has_in_pack', false, @$this->receiver->id, 18, true);

        $data = [
            'id' => @$this->receiver->id ?? 0, // both
            'uid' => @$this->receiver->uid ?? '', // both
            'name' => @$this->receiver->name ?: '', // both
            'image' => \App\Support\Avatar::of($this->receiver) ?: '',
            'exp'   => $this->exp ?? '',
            ...\App\Support\UserIdFields::fields($this->receiver),
            'level' => \App\Support\FeatureCalls::call('levels.card', ['receiver_img' => '', 'sender_img' => ''], 'mini', @$this->receiver->id), // refactor
            'colored_name' => (fn($c) => is_string($c) ? $c : '')($hasColor ? \App\Support\FeatureCalls::call('vip.card', '', 'ware', @$this->receiver->id, ['type' => 18, 'item' => 'color', 'isLatest' => false]) : null),
            'is_kicked' => (bool) $this->is_kicked,

        ];

        return $data;
    }
}
