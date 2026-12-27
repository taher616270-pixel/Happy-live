<?php

namespace Modules\AgencyApp\Services\Agencies;

use App\Support\Boundaries;
use Modules\AgencyApp\Entities\Agency;
use Modules\PaymentGateways\Entities\ShippingAgency;
use App\Models\User;
use Modules\Wallet\Entities\UserCoinLog;
use Modules\AgencyApp\Entities\UserTargetEarning;
use Modules\AgencyApp\Entities\UsersJoinedAgency;
use Illuminate\Support\Carbon;

/**
 * Extracted from App\Helpers\Common.
 * Moved verbatim.
 * Common::userJoinAgency/searchAgency/isReliableTransferEnabled/
 * canTransferToAgency/getEffectiveJoinPeriod/getCurrentBalance/
 * getCoinSubTypes/checkUserAgencyFrozen/currentUsdHistoryOwner are now
 * one-line delegators to this class.
 */
class AgencyMembershipService
{
    public static function currentUsdHistoryOwner($user_id, $month = null, $year = null)
    {
        if ($month == null) {
            $month = date('m');
        }

        if ($year == null) {
            $year = date('Y');
        }

        $dataQuery = User::where('id', $user_id);

        $id = $dataQuery->first();
        $agency = Agency::where('id', @$id->agency_id)->first();
        $Qa = UserTargetEarning::where('user_agency_id', @$agency->id)
            ->where('year', $year)
            ->where('month', $month);
        $target =  $Qa->sum('agency_earning_usd');
        $minValue = app(\Modules\AgencyApp\Contracts\TargetLadder::class)->lastUnderUsd($target);

        if (@$agency->app_owner_id == $user_id) {
            if ($month = date('m') && $year = date('Y')) {

                $total = (@$minValue->agency_share / 100) * $target;   // v 1
                return $total;
            }
            $target->sum('earning_usd');

            return  $target;
        } else {
            //            $result =$Qa->first();
            $result = UserTargetEarning::where('user_agency_id', @$agency->id)
                ->where('year', $year)
                ->where('month', $month)
                ->where("user_id", $user_id)
                ->first();
            return @$result->earning_usd ?? 0;
        }
    }

    public static function userJoinAgency($originalOwnerId, $newOwnerId, $agencyId)
    {
        $agencyUserJoined = UsersJoinedAgency::where([
            'user_id' => $originalOwnerId,
            'agency_id' =>  $agencyId,
            'type' => 2,
        ])->where('leave_date', null)->first();
        if ($agencyUserJoined) {
            $agencyUserJoined->leave_date = now();
            $agencyUserJoined->status = 'from admin';
            $agencyUserJoined->save();
        }
        $checkAgencyUser = UsersJoinedAgency::where([
            'user_id' => $newOwnerId,
            'agency_id' =>  $agencyId,
            'type' => 2,
        ])->where('leave_date', null)->exists();
        if (!$checkAgencyUser) {
            UsersJoinedAgency::create([
                'user_id' => $newOwnerId,
                'agency_id' =>  $agencyId,
                'type' => 2,
                'join_date' => now(),
                'status' => 'Joined'
            ]);
        }
        return true;
    }

    public static function searchAgency($id)
    {
        $agency = ShippingAgency::find($id);
        return $agency ?? 0;
    }

    public static function getEffectiveJoinPeriod($userId, $agencyId, $fromDate)
    {
        $from = Boundaries::startOfDate($fromDate);

        $latestJoin = UsersJoinedAgency::where('user_id', $userId)
            ->where('agency_id', $agencyId)
            ->where('type', 2)
            ->orderByDesc('join_date')
            ->value('join_date');

        $startDate = $latestJoin && Carbon::parse($latestJoin)->gt($from)
            ? Boundaries::startOfDate($latestJoin)
            : $from;

        $endDate = Boundaries::window(Boundaries::MONTH, $from)[1];

        return [
            'start_date' => $startDate->toDateString(),
            'end_date' => $endDate->toDateString(),
        ];
    }


    public static function getCurrentBalance(int $userId): int
    {
        $balance = User::where('id', $userId)->value('coin_balance') ?? 0;
        return $balance;
    }

    public static function getCoinSubTypes()
    {
        return UserCoinLog::query()
            ->select('sub_type')
            ->distinct()
            ->whereNotNull('sub_type')
            ->pluck('sub_type')
            ->toArray();
    }


    public static function checkUserAgencyFrozen(User $user): void
    {
        $ownedAgency = ShippingAgency::withoutGlobalScopes()
            ->where('app_owner_id', $user->id)
            ->whereNull('deleted_at')
            ->first();

        if ($ownedAgency && $ownedAgency->is_frozen) {
            throw new \Exception(__('frozen_agency_by_admin'));
        }
        if ($user->agency_id) {
            $hostAgency = ShippingAgency::withoutGlobalScopes()
                ->where('id', $user->agency_id)
                ->whereNull('deleted_at')
                ->first();

            if ($hostAgency && $hostAgency->is_frozen) {
                throw new \Exception(__('frozen_agency_by_admin'));
            }
        }
    }
}
