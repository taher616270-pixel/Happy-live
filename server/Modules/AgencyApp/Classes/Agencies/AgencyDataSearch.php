<?php

namespace Modules\AgencyApp\Classes\Agencies;


use Modules\AgencyApp\Entities\AgencyTargetEarning;
use Modules\AgencyApp\Entities\MonthlyDiamondReceive;
use App\Models\User;
use Modules\AgencyApp\Entities\UserTargetEarning;
use Illuminate\Http\Request;
use Modules\AgencyApp\Transformers\AgencyHostReportResource;

class AgencyDataSearch
{
    public function fetchData(Request $request)
    {
        $user = $request->user();
        $agency_id = $user->agency_id;
        $month = $request->month;
        $year = $request->year;
        $keyword = $request->keyword;

        $isCurrentPeriod = $this->isCurrentPeriod($month, $year);

        $dataQuery = $this->getDataQuery($agency_id, $month, $year, $isCurrentPeriod);
        if ($keyword != null) {
            $dataQuery = $dataQuery->fitterByUidUser($keyword);
        }
        $paginatedData = $this->paginateData($dataQuery, 15);
        $transformedData = AgencyHostReportResource::collection($paginatedData);

        //        $totalDiamond = $isCurrentPeriod ? $dataQuery->get()->sum('monthly_diamond_received') : $paginatedData->sum('target_diamonds');
        $users          = $dataQuery->get();
        $userIds = $users->pluck('id')->toArray();
        $totalDiamond = $isCurrentPeriod ? MonthlyDiamondReceive::whereIn('user_id', $userIds)->where('agency_id', $agency_id)->where('month', now()->month)->where('year', now()->year)->sum('monthly_diamond_received') : $users->sum('month_diamond');
        $totalusd     = $this->calculateTotalUSD($agency_id, $year, $month);
        $agencySalary = $this->getAgencySalary($agency_id, $month, $year);

        //        $responseData = [
        ////            'sum' => $totalDiamond ?: 0,
        ////            'sum_usd' => $totalusd ?: 0,
        ////            'Total_owner_usd' => $agencySalary->earning_usd ?? 0,
        //            'users' => $transformedData ?: 0,
        //        ];

        return $transformedData;
    }

    private function isCurrentPeriod($month, $year)
    {
        $currentMonth = date('m');
        $currentYear = date('Y');
        return $currentYear == $year && $currentMonth == $month;
    }

    private function getDataQuery($agency_id, $month, $year, $isCurrentPeriod)
    {
        //        if ($isCurrentPeriod) {
        return User::where('agency_id', $agency_id)->where(function ($query) {
            $query->where(function ($query) {
                $query->WhereDoesntHave('userAgencyJoined')->where(function ($query) {
                    $query->WhereHas('ownAgency')->orWhereHas('agencyJoinRequest', function ($query) {
                        $query->orderBy('id');
                    });
                });
            })->orWhereHas('userAgencyJoined', function ($query) {
                $query->orderBy('type')->orderBy('id');
            });
        });
        /*  } else {
            return UserTarget::where('agency_id', $agency_id)->where('add_year', $year)->where('add_month', $month)->orderBy('target_diamonds', 'desc')->with('user');
//            return History::where('agency_id', $agency_id)->where('year', $year)->where('month', $month)->orderBy('diamond', 'desc')->with('user');
        }*/
    }

    private function paginateData($query, $perPage = 15)
    {
        $page = request('page', 1);
        return $query->orderBy('id')->paginate($perPage, ['*'], 'page', $page);
    }

    private function calculateTotalUSD($agency_id, $year, $month)
    {
        $ta = UserTargetEarning::where('user_agency_id', $agency_id)->where('year', $year)->where('month', $month);
        return $ta->sum('earning_usd');
    }

    private function getAgencySalary($agency_id, $month, $year)
    {
        return AgencyTargetEarning::where('agency_id', $agency_id)->where('month', $month)->where('year', $year)->first();
    }
}
