<?php

namespace Modules\AgencyApp\Tests\Support\LegacyNames;

use Modules\AgencyApp\Entities\Agency;
use Modules\AgencyApp\Entities\Target;
use App\Models\User;
use Modules\AgencyApp\Entities\UserTargetEarning;

/*
 * FROZEN COPY of AgencyMembershipService::CurantUsdHistoryOwner exactly as it was on main before #458 (the internal money names were corrected).
 * It exists only so InternalMoneyNamesParityTest can run the OLD code and the NEW code over the same
 * rows and demand identical output. Do not "improve" it, and do not use it from application code.
 */

class LegacyAgencyMembership
{
    public static function CurantUsdHistoryOwner($user_id, $month = null, $year = null)
    {
        if ($month == null) {
            $month = date('m');
        }

        if ($year == null) {
            $year = date('Y');
        }

        $dataQuery = User::where('id', $user_id);

        $id = $dataQuery->first();
        $Agancy = Agency::where('id', @$id->agency_id)->first();
        $Qa = UserTargetEarning::where('user_agency_id', @$Agancy->id)
            ->where('year', $year)
            ->where('month', $month);
        $target =  $Qa->sum('agency_earning_usd');
        $minValue = Target::currentLadderQuery()->where('usd', '<', $target)
            ->orderBy('usd', 'desc')
            ->first();

        if (@$Agancy->app_owner_id == $user_id) {
            if ($month = date('m') && $year = date('Y')) {

                $total = (@$minValue->agency_share / 100) * $target;   // v 1
                return $total;
            }
            $target->sum('earning_usd');

            return  $target;
        } else {
            //            $result =$Qa->first();
            $result = UserTargetEarning::where('user_agency_id', @$Agancy->id)
                ->where('year', $year)
                ->where('month', $month)
                ->where("user_id", $user_id)
                ->first();
            return @$result->earning_usd ?? 0;
        }
    }
}
