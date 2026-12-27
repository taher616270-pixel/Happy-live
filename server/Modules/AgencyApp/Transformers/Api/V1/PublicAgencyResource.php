<?php

namespace Modules\AgencyApp\Transformers\Api\V1;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\AgencyApp\Support\AgencyRosterFields;

/**
 * What anybody may read of an agency (owner 11-20: the agency's page is open to every user): its name, logo, notice, bio, type, country, how many
 * members it has, who owns it (name, uid, picture), who runs it and its top receivers (admins, star: both already open to every user in
 * agencies/filter and agencies/admins|stars), and whether the viewer asked to join. Written as a list of what is in, never as the full page with parts blanked: the
 * agency's phone, its month's target, its gift logs, its members, the owner's phone and diamonds are not here, so a field added
 * to the full page later is not public by default. The keys are the full page's own, so the app reads it with the model it has.
 */
class PublicAgencyResource extends JsonResource
{
    public function toArray($request)
    {
        $viewer = $request->user();

        return [
            'id' => (int) $this->id,
            'name' => $this->name ?: '',
            'notice' => $this->notice ?: '',
            'img' => $this->img ?: '',
            'agency_type' => $this->type == 1 ? 'hosts ' : ($this->type == 2 ? 'shipping' : ''),
            'num_of_hosts' => (int) ($this->members_count ?? 0),
            'owner' => $this->owner ? [
                'id' => (int) $this->owner->id,
                'uid' => $this->owner->uid,
                'name' => $this->owner->name ?: '',
                'profile' => new ProfileForAjancyResource($this->owner->profile),
            ] : ['id' => 0, 'uid' => '', 'name' => '', 'profile' => ['image' => '']],
            // 3: the viewer is no member and no manager of this agency (the app shows what a visitor can do)
            'user_agency_status' => 3,
            'bio' => $this->contents,
            // what agencies/filter already gives every user about every agency (its country, who runs it, its top receivers), and whether this
            // viewer has asked to join: the page of a visitor who came from a profile shows the same as the one who came from the list
            'country' => AgencyRosterFields::country($this->resource),
            'admins' => AdminsAgencyResource::collection($this->admins),
            'star' => AgencyRosterFields::star($this->resource),
            'is_join_request' => AgencyRosterFields::joinRequested($this->resource, $viewer?->id),
        ];
    }
}
