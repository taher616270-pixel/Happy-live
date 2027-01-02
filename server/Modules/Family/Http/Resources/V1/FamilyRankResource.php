<?php

namespace Modules\Family\Http\Resources\V1;

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use JsonSerializable;

class FamilyRankResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param Request $request
     * @return array|Arrayable|JsonSerializable
     */
    public function toArray($request)
    {


        $isMine = (bool) ($this->is_me ?? false);

        // `rank` is the position; the total ships as `score` to that family's own members only, see
        // FamilyService::stampFamilyRanks().
        $row = [
            'id'        => @$this->family?->id ?? 0,
            'name'      => @$this->family?->name ?? '',
            'introduce' => @$this->family?->introduce ?? '',
            'image'     => @$this->family?->image ?? '',
            'rank'      => $this->rank_position ?? 0,
            'is_me'     => $isMine,
            'country'=> [
                'id' =>@$this->family?->owner->country->id ?? 0,
                'name' => @$this->family?->owner->country->name ?? '',
                'flag' => @$this->family?->owner->country->flag ?? '',
            ],
            'level'=>@$this->family->level?:'',
        ];

        // The coin total is the family's own business; the step to the family
        // above is the board's whole point and ships on every row.
        $row['gap_to_above'] = $this->gap_to_above;
        $row['gap_to_above_text'] = $this->gap_to_above === null
            ? null
            : numToString($this->gap_to_above);

        if ($isMine) {
            $score = (int) ceil((float) ($this->coins ?? 0));
            $row['score'] = $score;
            $row['score_text'] = numToString($score);
        }

        return $row;
    }
}
