<?php

namespace Modules\Family\Http\Resources\V1;

use Carbon\Carbon;
use Modules\Family\Entities\Family;
use Illuminate\Http\Resources\Json\JsonResource;
use stdClass;

class NewFamilyUserResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
        return [
            'id'    => $this->id,
            'user'  => [

                'id'        => @$this->user->id ?? 0,
                'uid'        => (string)(@$this->user->uid ?? 0),
                'name'      => @$this->user->name,
                ...\App\Support\UserIdFields::fields($this->user),
                'profile'   => [
                    'image'     => \App\Support\Avatar::of($this->user)?:'',
                    'gender'    => \App\Support\UserPayload::value(null, 'gender', $this->user, null) ?? 0,
                    'age'       => @Carbon::parse (\App\Support\UserPayload::value(null, 'birthday', $this->user, null))->age ?? 0,
                    'country'   => @$this->user->country?:'',

                ],

                ...(\App\Support\FeatureCalls::has('vip.card') ? ['vip' => \App\Support\FeatureCalls::call('vip.card', new \stdClass(), 'card', $this)] : []),
                'level'=> $this->user ? \App\Support\FeatureCalls::call('levels.card', self::closedLevelCard(), 'center', @$this->user) : new stdClass(), // both
                ...(\App\Support\FeatureCalls::has('mall.user_dress') ? [
                    'frame' => \App\Support\FeatureCalls::call('mall.user_dress', '', @$this->user?->id, @$this->user?->dress_1, 4, 'img2', true) ?: \App\Support\FeatureCalls::call('mall.user_dress', '', @$this->user?->id, @$this->user?->dress_1, 4, 'img1', true),
                    'frame_id' => @$this->dress_1,
                ] : []),
                'type_user'            => intval(@$this->user->type_user) ?: 0, // both
            ],
            'time'  =>\Carbon\Carbon::parse($this->created_at)->diffForHumans(),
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
