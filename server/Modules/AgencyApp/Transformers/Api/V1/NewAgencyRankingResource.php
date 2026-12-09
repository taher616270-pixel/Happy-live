<?php

namespace Modules\AgencyApp\Transformers\Api\V1;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\AgencyApp\Entities\Agency;
use Modules\AgencyApp\Entities\UserTargetEarning;

class NewAgencyRankingResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */


    public function toArray($request)
    {
        $agencyId = $this->ranker?->id;

        // Both `exp` (what the agency collected) and `target` (its salary
        // commission threshold) are money figures about someone else's agency.
        // They ship only to the people who run that agency.
        $maySeeScore = \App\Support\FeatureCalls::call('score_visibility.may_see_agency_score', false, $agencyId);

        if (! $maySeeScore) {
            return $this->identityOnly($request, false);
        }

        // `$this->ranker` is an Agency, and `agencies` has no `agency_id`
        // column — the ranking hydrator selects only
        // [id, name, notice, phone, img, app_owner_id]
        // (RankingRepository::hydrateAgencyRanking). So this read was
        // `->agency_id` === null, which Eloquent turns into
        // `WHERE user_agency_id IS NULL`, and there are no such rows:
        // measured 2026-09-06, `user_target_earnings WHERE user_agency_id IS NULL`
        // = 0 on every database measured (the demo and the clients), while 1..4 agencies per client
        // have a non-zero agency_earning_usd sum. $target came back 0, so
        // `Target::where('usd','<',0)` matched nothing (the cheapest tier is
        // usd 40..80 across the four) and `target` shipped as a hard 0 for
        // every agency on the board — verified live on the demo, where the
        // agency's OWN owner got `"exp":112262,"target":0`.
        $target = UserTargetEarning::where('user_agency_id', $this->ranker?->id)->sum('agency_earning_usd');

        // Calculate the agency share threshold based on the target

        $minValue = app(\Modules\AgencyApp\Contracts\TargetLadder::class)->lastUnderUsd($target);

        $result = (@$minValue->agency_share / 100) * @$target;

        // $target =Target::where('level',$this->id)->first();
        // // $target_usd =Agency::where('id',$this->id)->sum('target_usd');
        // $Theratio=$target->agency_share /100;
        // $All=$target->usd* $Theratio ;
        /** @var Agency $this*/
        return $this->identityOnly($request, true) + [
            'exp' => $this->total_gifts,
            'target' => $result ?: 0,
        ];
    }

    /**
     * Everything about the ranked agency that is not a money figure.
     *
     * The owner card is MyDataForAgencyResource, which is also used inside an
     * agency's own member listing and legitimately carries `diamonds` there.
     * On a public board that key is the owner's monthly earnings, so it is
     * dropped here unless the viewer runs this agency. Same shape either way -
     * the key is absent, never zeroed, so no one can read a number off it.
     *
     * @return array<string, mixed>
     */
    private function identityOnly($request, bool $maySeeScore): array
    {
        // An agency whose owner was deleted has a null owner (the seat stays
        // vacant). MyDataForAgencyResource calls methods on the wrapped model,
        // so one such agency used to 500 the whole board. Same empty card as
        // AgencyDetailsResource / AllDataAgencyResource.
        $ownerUser = $this->ranker?->owner;
        $owner = $ownerUser
            ? (new MyDataForAgencyResource($ownerUser))->toArray($request)
            : [
                'id'         => 0,
                'uid'       => '',
                'target_usd' => 0,
                'name'       => '',
                'profile'    => ['image' => ''],
            ];

        if (! $maySeeScore) {
            unset($owner['diamonds']);
        }

        return [
            'rank' => $this->rank ?? 0,
            // The step to the agency directly above, on every row and for every
            // reader. It is a difference, not a total, and it is the one figure
            // the board is actually read for; the absolute `exp` above stays
            // behind maySeeAgencyScore().
            'gap_to_above' => $this->gap_to_above,
            'gap_to_above_text' => $this->gap_to_above === null
                ? null
                : numToString($this->gap_to_above),
            'id' => $this->ranker?->id ?: 0,
            'name' => $this->ranker?->name ?: '',
            'notice' => $this->ranker?->notice ?: '',
            'phone' => (string) $this->ranker?->phone ?: "",
            'img' => $this->ranker?->img ?: '',
            'owner' => $owner,
        ];
    }
}
