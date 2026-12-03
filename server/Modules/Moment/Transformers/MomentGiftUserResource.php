<?php


namespace Modules\Moment\Transformers;
use App\Helpers\Common;
use Illuminate\Http\Resources\Json\JsonResource;

class MomentGiftUserResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {

        $data = [
            'id'   => $this->user?->id,
            'uid' => $this->user?->uid,
            'name' => $this->user?->name ?: '',
            'image' => \App\Support\Avatar::of($this->user) ?? '',
            // the level badges are the levels feature's, asked by its call: '' when it is not installed
            'level' => array_merge(self::closedLevelCard(), [
                'receiver_img' => (string) \App\Support\FeatureCalls::call('levels.user_badge_image', '', $this->user, 'receiver'),
                'sender_img' => (string) \App\Support\FeatureCalls::call('levels.user_badge_image', '', $this->user, 'sender'),
            ]),
             'total_num_gift'=> (int)$this->num,

        ];
        return $data;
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