<?php

namespace Modules\Profile\Social\Http\Resources;

use Carbon\Carbon;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Profile\Social\Http\Resources\Concerns\ListsPeopleWithLevels;

/** A person who looked at my profile. */
class UserVisitorResource extends JsonResource
{
    use ListsPeopleWithLevels;

    public function toArray($request)
    {
        return [
            'id' => @$this->id,
            'name' => @$this->name ?: '',
            'visit_time' => Carbon::parse(@$this->pivot->updated_at)->setTimezone($request->hasHeader('tz') ? $request->header()['tz'][0] : 'UTC')->format('Y-m-d H:i:s'),
            'profile' => [
                'image' => \App\Support\Avatar::of($this),
            ],
            ...$this->look(),
            'is_follow' => $this->followedByAuthUser !== null,
            'type_user' => @$this->type_user ?? 0,
            ...\App\Support\UserIdFields::fields($this),
        ];
    }
}
