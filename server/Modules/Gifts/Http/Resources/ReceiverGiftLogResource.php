<?php

namespace Modules\Gifts\Http\Resources;
use App\Helpers\StorageHelper;

use Illuminate\Http\Resources\Json\JsonResource;

class ReceiverGiftLogResource extends JsonResource
{

    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
        // The row is a GiftLog-like object (stars of an agency page) OR a plain array [receiver, exp] (FilterAgencyResource builds those):
        // reading it as an object threw on the array and, behind the @s, blanked the user and the exp (#760).
        $row = $this->resource;
        $receiver = is_array($row) ? ($row['receiver'] ?? null) : ($row->receiver ?? null);
        $exp = is_array($row) ? ($row['exp'] ?? 0.0) : ($row->exp ?? 0.0);
        $hasColor = $receiver instanceof \App\Models\User ? (bool) \App\Support\UserPayload::value($this, 'bag_color_name', $receiver, false) : false;

        $data = [
            'id' => @$receiver->id ?? 0, // both
            'uid' => @$receiver->uid ?? '', // both
            'name' => @$receiver->name ?: '', // both
            'image' => \App\Support\Avatar::of($receiver) ?: '',
            'exp'   => number_format(floatval($exp)) ?? '',
            ...\App\Support\UserIdFields::fields($receiver),
            'level' => \App\Support\FeatureCalls::call('levels.card', ['receiver_img' => '', 'sender_img' => ''], 'miniV2', @$receiver), // refactor
            'colored_name' => (fn($c) => is_string($c) ? $c : '')($hasColor ? \App\Support\FeatureCalls::call('vip.card', null, 'wareV2', @$receiver, ['type' => 18, 'item' => 'color', 'isLatest' => false]) : null),

        ];

        return $data;
    }
}
