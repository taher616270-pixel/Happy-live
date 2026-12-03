<?php

namespace Modules\PaymentGateways\Http\Resources;
use App\Helpers\StorageHelper;

use App\Helpers\Common;
use Illuminate\Http\Resources\Json\JsonResource;

class GeneralUserResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
        $hasColor = \App\Support\UserPayload::value($this, 'colored_name', $this->resource, false);

        $coloredName = $hasColor ? \App\Support\FeatureCalls::call('vip.card', null, 'wareV2', $this->resource, ['type' => 18, 'item' => 'color', 'isLatest' => false]) : null;

        return [
            'id'   => @$this->id,
            'uid' => @$this->uid,
            'name' => @$this->name ?: '',
            'image' => \App\Support\Avatar::of($this) ?? '',
            ...\App\Support\UserIdFields::fields($this),
            'level' => \App\Support\FeatureCalls::call('levels.card', self::closedLevelCard(), 'cached', $this->resource),

            'colored_name' => (fn($c) => is_string($c) ? $c : '')($coloredName),
        ];
    }

    /** the card of a user with no level at all (the answer when no feature keeps ladders) */
    private static function closedLevelCard(): array
    {
        return [
            'receiver_num' => 0, 'receiver_img' => '', 'sender_num' => 0, 'sender_rem' => 0.0, 'receiver_rem' => 0.0, 'sender_img' => '',
            'receiver_level' => 0, 'next_receiver_num' => 0, 'next_receiver_level' => 0, 'sender_level' => 0, 'next_sender_num' => 0,
            'next_sender_level' => 0, 'prev_receiver_num' => 0, 'prev_sender_num' => 0, 'current_receiver_num' => 0, 'current_sender_num' => 0,
            'exp_sender' => 1, 'exp_receiver' => 1, 'rt' => 0, 'st' => 0, 'rc' => 0, 'sc' => 0, 'receiver_per' => 1.0, 'sender_per' => 1.0,
        ];
    }
}
