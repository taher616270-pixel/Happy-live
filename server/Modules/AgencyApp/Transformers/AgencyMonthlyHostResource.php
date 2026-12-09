<?php

namespace Modules\AgencyApp\Transformers;

use App\Support\Boundaries;
use Modules\AgencyApp\Entities\AgencyJoinRequest;
use Modules\AgencyApp\Entities\UserTargetEarning;
use Carbon\Carbon;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Auth;

class AgencyMonthlyHostResource extends JsonResource
{
   
    public function toArray($request)
    {
        $user = Auth::user();
        $previousMonth = Boundaries::range(Boundaries::DAY)[0]->subMonth();
        $user_sallary = UserTargetEarning::where(['user_id' => $this->id, 'month'=> $previousMonth->format('m'), 'year'=> $previousMonth->format('Y')])->first();
        $join_date = AgencyJoinRequest::where(['user_id' => $this->id, 'agency_id'=>$user->agency_id])->first()?->updated_at;

        $last_month_di = 0;
        if ($user_sallary) {
            $stringWithoutSpaces = str_replace(' ', '', $user_sallary->diamond);
            $parts = explode('/', $stringWithoutSpaces);
            $last_month_di = intval($parts[0]);
        }
        // this month's friends, visitors and follows of the host: the social feature answers (0 on a server without it)
        $from = Boundaries::range(Boundaries::MONTH)[0];
        $to = Boundaries::window(Boundaries::MONTH)[1];
        $friends    = \Modules\Profile\Social\Api\Social::graph()->countsBetween([$this->id], $from, $to)['friends'];
        $visitors   = \Modules\Profile\Social\Api\Social::visits()->countBetween([$this->id], $from, $to);
        $follows    = \Modules\Profile\Social\Api\Social::graph()->followsMadeBetween((int) $this->id, $from, $to);
        return [
            'id' => $this->id,
            'uid' => $this->uid,
            'name' => $this->name,
            'image' => \App\Support\Avatar::of($this),
            // Agency-scoped, not personal — see AgencyHostResource.
            'monthly_diamond' => $this->getMonthlyDiamondReceivedForAgency($this->agency_id),
            'last_month_diamond' => $last_month_di,
            'date_of_join' => $join_date,
            'visitors' => $visitors,
            'followers' => $follows,
            'friends' => $friends,
            'last_active' =>  Carbon::parse($this->online_time)->toDateTimeString(),
        ];
    }
}
