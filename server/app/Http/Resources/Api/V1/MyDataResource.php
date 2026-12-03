<?php

namespace App\Http\Resources\Api\V1;

use Carbon\Carbon;
use App\Models\User;
use App\Helpers\Common;
use Illuminate\Http\Resources\Json\JsonResource;

class MyDataResource extends JsonResource
{
    public function toArray($request)
    {

        $counters = [];

        if ($request->show_counter) {
            $userCounterServices = new \App\Services\UserCounterServices();

            $types = ['system_message'];
            // the badges an installed feature registered (UnreadCounters) ride along under their own names
            $types = array_merge($types, array_values(array_diff(app(\App\Support\Counters\UnreadCounters::class)->types(), ['message'])));

            $counters = $userCounterServices->getUserCountsV2($this->resource, $types);

            // a feature may answer one counter under a second name too (UnreadCounters::alias)
            foreach (app(\App\Support\Counters\UnreadCounters::class)->aliases() as $alias => $type) {
                $counters[$alias] = $counters[$type] ?? 0;
            }

            $counters['message'] = $userCounterServices->getCountByType($this->resource, 'message');
        }

        /** @var User $this */

        $uid = @$this->uid;
        $data = [
            'id' => @$this->id,
            'notification_id' => @$this->notification_id ?: "",
            'name' => @$this->name ?: 'user' . ' ' . '#' . $uid,
            'firebase_uid' => (string)@$this->firebase_uid ?: '',

            // what an installed feature adds to this answer
            // is in the extras below: a base without them answers none of those keys

            // is_first / needs_info / missing_info: whether the details screen must show, and what is missing (the base's name and photo, the features' fields)
            ...\App\Support\Identity\FirstInfo::answer($this->resource),

            'uid' => $uid,
            'bio' => @$this->bio ?: '',
            ...\App\Support\UserPayload::sharesAnswer('total_views', (int) $this->id),
            // the keys the installed features add to this answer (none installed: none in the answer)
            ...\App\Support\UserPayload::extras($this, 'my_data', $this->resource),

            'Last_seen' => Carbon::createFromTimestamp((int) $this->online_time)->format('d/m/y H:i'),
            'type_user' => intval(@$this->type_user) ?: 0,

            'gender' => \App\Support\UserPayload::value(null, 'gender', $this->resource, null),
            ...\App\Support\UserIdFields::fields($this),
            $this->mergeWhen($request->show_counter == true, [
                'unread_counter'       =>  $counters,
            ]),
            'company_number' => Common::getConfig('company_number'),

        ];

        if ($this->first_login_date) {
            $data['first_login_date'] = $this->first_login_date->format('Y-m-d H:i:s');
        }
        return $data;
    }

}
