<?php

namespace Modules\Family\Http\Resources\V1;

use Carbon\Carbon;
use Illuminate\Http\Resources\Json\JsonResource;

class MembersUserResource extends JsonResource
{
    private $familyId;

    public function __construct($resource, $familyId = null)
    {
        parent::__construct($resource);
        $this->familyId = $familyId;
    }

    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
        $data = [
            'id' => @$this->id,
            'family_id' => (int)$this->familyId ? (string)$this->familyId: (string)$request->family_id, // Include family_id in the response
            'name' => @$this->name ?: '',
            'profile' => [
                'image' => \App\Support\Avatar::of($this),
                'age' => Carbon::parse(\App\Support\UserPayload::value(null, 'birthday', $this->resource, null))->age,
                'gender' => (int)(\App\Support\UserPayload::value(null, 'gender', $this->resource, null) ?? 1),
            ],
            'type_user'            => intval(@$this->type_user) ?: 0, // both
            $this->mergeWhen(\App\Support\FeatureCalls::has('vip.card'), ['vip_level' => $this->UserVip->level ?? 0]),
            $this->mergeWhen(\Modules\Family\Support\FamilyVipIcons::available(), fn () => \Modules\Family\Support\FamilyVipIcons::of((int) $this->id)),
            'uid'                 => @$this->uid, // both
            ...\App\Support\UserIdFields::fields($this),
            $this->mergeWhen(isset(request()->family_status), [
                'family_status' => request()->family_status
            ]),
            $this->mergeWhen(\App\Support\FeatureCalls::has('mall.user_dress'), fn () => [
                'frame_id' => @$this->dress_1,
                'frame' => \App\Support\FeatureCalls::call('mall.user_dress', '', @$this->id, @$this->dress_1, 4, 'img2', true) ?: \App\Support\FeatureCalls::call('mall.user_dress', '', @$this->id, @$this->dress_1, 4, 'img1', true),
            ]),
            'is_family_admin'=> @$this->is_family_admin,
        ];

        return $data;
    }
}
