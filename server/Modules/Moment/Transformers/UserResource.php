<?php

namespace Modules\Moment\Transformers;

use App\Support\FeatureCalls;
use App\Support\UserPayload;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    /** set on the author by MomentFeed::decorate for a whole list: whether the viewer follows / is a friend of this person (absent: asked of the graph) */
    public const VIEWER_FOLLOWS = 'viewer_follows';
    public const VIEWER_FRIEND = 'viewer_friend';

    /**
     * Transform the resource into an array.
     *
     * @param Request
     * @return array
     */
    public function toArray($request)
    {
        // what the user wears and the VIP badge are the bag's and the VIP's: asked through the user payload, empty without them
        $vip = UserPayload::value($this, 'worn_vip', $this->resource, ['vip_img' => '', 'colored_name' => '']);
        $worn = UserPayload::value($this, 'worn_pack', $this->resource, ['frame' => '', 'frame_id' => '0', 'has_color_name' => false, 'colored_name' => '']);

        return [
            'id'                 => @$this->id, // both
            'uid'               => @$this->uid ?? '', // both
            'name'               => @$this->name ?: '', // both
            'image'              => \App\Support\Avatar::of($this) ?: '', // both
            ...\App\Support\UserIdFields::fields($this),
            // the level badges are the levels feature's, asked by its call: '' when it is not installed
            'receiver_img'       => (string) FeatureCalls::call('levels.user_badge_image', '', $this->resource, 'receiver'), // both
            'sender_img'         => (string) FeatureCalls::call('levels.user_badge_image', '', $this->resource, 'sender'), // both
            'vip'                => $vip['vip_img'] !== '' ? 1 : 0, // both
            'new_vip'            => $vip, // both
            'has_color_name'     => $worn['has_color_name'], // both
            'color_name'   => $worn['colored_name'],

            'frame_id'           => $worn['frame_id'],
            'frame'              => $worn['frame'],
            'type_user'            => intval(@$this->type_user) ?: 0, // both
            'age'    => Carbon::parse(\App\Support\UserPayload::value(null, 'birthday', $this->resource, null))->age,
            'gender' => \App\Support\UserPayload::value(null, 'gender', $this->resource, null) ?? 1,
            'is_follow'            => $this->resource->getAttribute(self::VIEWER_FOLLOWS) ?? \Modules\Profile\Social\Api\Social::graph()->isFollowing((int) auth()->id(), (int) $this->id),
            'is_friend'            => $this->resource->getAttribute(self::VIEWER_FRIEND) ?? \Modules\Profile\Social\Api\Social::graph()->isFriend((int) $this->id, (int) auth()->id()),
            'user_types' => $this->user_types,
            'deleted_at' => $this->deleted_at,
        ];
    }
}
