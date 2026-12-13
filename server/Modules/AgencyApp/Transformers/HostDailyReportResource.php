<?php

namespace Modules\AgencyApp\Transformers;

use App\Support\Boundaries;
use Modules\AgencyApp\Entities\AgencyJoinRequest;
use Carbon\Carbon;
use Illuminate\Http\Resources\Json\JsonResource;

class HostDailyReportResource extends JsonResource
{
   
    public function toArray($request)
    {
        $join_date = AgencyJoinRequest::where(['user_id' => $this->id, 'agency_id'=>$this->agency_id])->first()?->updated_at;

        $days       = app(\Modules\AgencyApp\Support\MicHours::class)->daysWithHoursUpTo((int) $this->id, $request->date);

        $hours      = app(\Modules\AgencyApp\Support\MicHours::class)->hoursOnDate((int) $this->id, $request->date);
        // the day's visitors, follows and friends of the host: the social feature answers (0 on a server without it)
        $from = Boundaries::startOfDate($request->date);
        $to = Boundaries::window(Boundaries::DAY, Boundaries::startOfDate($request->date))[1];
        $visitors   = \Modules\Profile\Social\Api\Social::visits()->countBetween([$this->id], $from, $to);
        ['follows' => $follows, 'friends' => $friends] = \Modules\Profile\Social\Api\Social::graph()->countsBetween([$this->id], $from, $to);

        return [
            'date'       => $request->date,
            'agency_id'  => $this->agency_id,
            'uid'       => $this->uid,
            'join_date'  => $join_date,
            'name'       => $this->name,
            'days'       => $days,
            'hours'      => $hours,
            'visitors'   => $visitors,
            'follows'    => $follows,
            'friends'    => $friends,
        ];
    }
}
