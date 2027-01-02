<?php

namespace Modules\Family\Http\Resources\V2;

use Modules\Family\Http\Resources\V1\ShortFamilyUserResource;
use Modules\Family\Entities\Family;
use Illuminate\Http\Resources\Json\JsonResource;

class FamilyResource extends JsonResource
{

    /** the owner is a user row, not a membership row: the same keys the member lists carry */
    private function ownerCard(object $owner): array
    {
        return [
            'id' => $owner->id,
            'is_family_admin' => @$owner->is_family_admin,
            'name' => $owner->name,
            'profile' => ['image' => \App\Support\Avatar::of($owner)],
            'family_status' => 2,
            'type_user' => intval(@$owner->type_user) ?: 0,
        ];
    }

    public function toArray($request)
    {
        $currentUser  = $request->user();
        $userId = @$currentUser->id;


        return [
            'id'                 => @$this->id,
            'name'               => @$this->name ?: '',
            'introduce'          => @$this->introduce ?: '',
            'image'              => @$this->image ?: '',
            'max_num_of_members' => @$this->num ?: 0,
            'max_num_of_admins'  => @$this->num_admins ?: 0,
            'owner'              => $this->owner ? $this->ownerCard($this->owner) : new \stdClass(),
            'am_i_member'        => $this->amMember($userId),
            'am_i_owner'         => $this->amOwner($userId) ,
            'am_i_admin'         => (bool)$this->id == @$currentUser->family_id && @$currentUser->is_family_admin,
            'members'            => ShortFamilyUserResource::collection($this->members),
            'num_of_requests'    => $this->users_requests_count,
            'num_of_members'     => $this->members_count,
            'level'              => @$this->level ?: '',

        ];
    }
}
