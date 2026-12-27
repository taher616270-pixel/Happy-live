<?php

namespace Modules\AgencyApp\Services\Domain;

use App\Support\Boundaries;
use Exception;
use Carbon\Carbon;
use App\Models\User;
use Modules\AgencyApp\Entities\Agency;
use App\Helpers\Common;
use Modules\AgencyApp\Entities\UserTargetEarning;
use App\Helpers\UserCommon;
use Modules\AgencyApp\Entities\AgencyJoinRequest;
use Modules\AgencyApp\Entities\UsersJoinedAgency;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Notifications\AcceptAgency;
use Modules\AgencyApp\Notifications\RefuseAgency;
use Modules\AgencyApp\Entities\UserTarget;
use Modules\AgencyApp\Services\Earnings\AgencyTargetPeriod;
use Modules\AgencyApp\Support\TargetPeriod;
use Illuminate\Support\Facades\Storage;
use App\Exceptions\CValidationException;
use App\Domain\Repositories\UserRepository;
use Modules\AgencyApp\Traits\AuthorizesAgencyAccess;
use Modules\AgencyApp\Repositories\AgencyRepository;
use Modules\Gifts\Support\GiftLedger\GiftLedger;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Notifications\SendQueuedNotifications;
use Modules\AgencyApp\Repositories\UserEarningsRepository;
use Modules\AgencyApp\Repositories\AgencyEarningsRepository;
use Modules\AgencyApp\Repositories\AgencyUserJobRepository;
use Modules\AgencyApp\Repositories\AdditionalInfoRepository;
use Modules\PaymentGateways\Repositories\ShippingAgencyRepository;
use Modules\AgencyApp\Repositories\AgencyJoinRequestRepository;
use Modules\AgencyApp\Repositories\UsersJoinedAgencyRepository;
use Modules\AgencyApp\Repositories\LeaveAgencyRequestRepository;
use Modules\AgencyApp\Transformers\AgencyHostResource;
use Modules\AgencyApp\Transformers\Api\V1\AgencyCurrentMonthResource;
use Modules\AgencyApp\Transformers\Api\V1\AgencyUsersTargetResource;
use Modules\AgencyApp\Transformers\AgencyMonthlyHostResource;

/** what the app reads of agencies: lists, searches, members, ranks, the agency's own data (the agencies split, card 8: moved verbatim out of AgencyService) */
trait AgencyReads
{
    public function find($agencyId)
    {
        $agency = $this->agencyRepository->findById($agencyId);
        if (!$agency) throw new Exception(__('agencyapp::api_responses.agency'));
        return $agency;
    }

    public function gitOldAgencies($userId)
    {
        $user = $this->agencyRepository->gitOldAgencies($userId);
        return $user;
    }

    /** $year and $month are whole numbers the caller checked (TargetMonth); never read off the request here */
    public function agencyTarget($userId, $user, int $year, int $month, int $page = 1)
    {
        $target = $this->userSalaryRepository->newUserSalary($user->id, $month, $year);
        // the ladder in force (as the admin has set it), never a level of another generation (backlog 151, 11-21)
        $minValue = app(\Modules\AgencyApp\Contracts\TargetLadder::class)->lastUnderUsd($target);
        $result = (@$minValue->agency_share / 100) * @$target;
        $usersTargetDetails = \App\Models\User::where('agency_id', $userId)->with([
            'targets' => function ($query) use ($userId, $month, $year) {
                $query->where('agency_id', $userId)->whereMonth('created_at', $month)->whereYear('created_at', $year);
            },
        ])->paginate(10, ['*'], 'page', $page);

        $hours = app(\Modules\AgencyApp\Support\MicHours::class)->hoursInMonth((int) $user->id, (int) $year, (int) $month);
        $minutes = $hours * 60;
        $hasColor = \App\Support\FeatureCalls::call('mall.has_in_pack', false, @$user->id, 18, true);

        return [
            'success' => true,
            'message' => 'successfully',
            'data' => [
                'user' => [
                    'days'    => $user->getTotalDays(),
                    'type'    => $user->type_user,
                    'minutes' => $minutes,
                    ...\App\Support\UserIdFields::fields($user),
                    'colored_name' => (fn($c) => is_string($c) ? $c : '')($hasColor ? \App\Support\FeatureCalls::call('vip.card', '', 'ware', @$user->id, ['type' => 18, 'item' => 'color', 'isLatest' => false]) : null),
                ],

                'target' => floor($target),
                'rate_percentage' => $result,
                'users_target' => AgencyUsersTargetResource::forMonth($usersTargetDetails, $year, $month),
            ],
            'status' => 200,
        ];
    }

    /** $year, $month and $page are whole numbers the controller checked (TargetMonth) */
    public function stars($agencyId, int $year, int $month, int $page = 1)
    {
        $start = Boundaries::startOfDate(sprintf('%04d-%02d-01', $year, $month))->utc();
        $end = Boundaries::window(Boundaries::MONTH, Boundaries::startOfDate(sprintf('%04d-%02d-01', $year, $month)))[1]->utc();

        return \Modules\AgencyApp\Services\Agencies\HostGiftReads::boardPage(GiftLedger::SIDE_RECEIVER, (int) $agencyId, $start, $end, 10, $page);
    }

    public function heroes($agencyId, int $year, int $month, int $page = 1)
    {
        $start = Boundaries::startOfDate(sprintf('%04d-%02d-01', $year, $month))->utc();
        $end = Boundaries::window(Boundaries::MONTH, Boundaries::startOfDate(sprintf('%04d-%02d-01', $year, $month)))[1]->utc();

        return \Modules\AgencyApp\Services\Agencies\HostGiftReads::boardPage(GiftLedger::SIDE_SENDER, (int) $agencyId, $start, $end, 10, $page);
    }

    public function agencyMembers($agencyId, $page = 1, $perPage = 20)
    {
        $agency = $this->agencyRepository->findById($agencyId);
        if (!$agency) throw new Exception(__('agencyapp::api_responses.agency'));
        return $this->agencyRepository->members($agency, $perPage, $page);
    }

    public function listOption($agencyId)
    {
        $agency = $this->agencyRepository->getWithSelectMonthAndYear($agencyId);

        $createdAt   = $agency->created_at;
        $currentDate = now();

        $monthsToInclude = [];
        while ($createdAt <= $currentDate) {
            $month = $createdAt->format('m');
            $year  = $createdAt->format('Y');

            // Only add if the month and year are not the same as the current date
            if ($month !== $currentDate->format('m') || $year !== $currentDate->format('Y')) {
                $monthsToInclude[] = [
                    'month' => $month,
                    'year' => $year,
                ];
            }
            // Clone the date object before adding the month
            $createdAt = clone $createdAt;
            $createdAt->addMonth(); // Move to the next month
        }

        // Add the current month and year
        $monthsToInclude[] = [
            'month' => $currentDate->format('m'),
            'year' => $currentDate->format('Y'),
        ];

        return $monthsToInclude;
    }

    public function historySearch($agencyId, $request)
    {
        // a user without an agency (id 0 or less) belongs to nobody: the rows stamped with agency 0 are other people's, so nothing of them is read
        if ((int) $agencyId <= 0) {
            return [
                'sum' => 0,
                'sum_usd' => 0,
                'Total_owner_usd' => 0,
                'users' => AgencyCurrentMonthResource::collection(new \Illuminate\Pagination\LengthAwarePaginator([], 0, 15, 1, ['path' => request()->url(), 'pageName' => 'page'])),
            ];
        }

        $month        = $request->month;
        $year         = $request->year;
        $CurrentMonth = date('m'); // Get the current month as a two-digit number (e.g., 08 for August)
        $CurrentYear  = date('Y');
        if ($CurrentYear == $year && $CurrentMonth == $month) {
            $perPage = 15;                 // Number of items per page
            $page    = request('page', 1); // Get the current page number from the request, default to 1
            $dataQuery = app(\Modules\AgencyApp\Services\AgencyUsers::class)->findUsersByAgencyIdI($agencyId);
            $paginatedData = $dataQuery->paginate($perPage, ['*'], 'page', $page);
            $data =  $dataQuery->with('userSallary')->get();
            $totalDiamond = $data->sum('monthly_diamond_received');
        } else {
            // a past month is read from the closed earnings rows of that month (the diamonds a member achieved in it), not from a log nobody writes
            // one line per member: a member can have several closed rows in a month (a window closes when the tier, the system or the
            // agency changes)
            $rows = \Modules\AgencyApp\Entities\UserTargetEarning::query()
                ->where('user_agency_id', $agencyId)->where('month', (int) $month)->where('year', (int) $year)
                ->whereHas('user')->with('user')->get();
            $data = $rows->groupBy('user_id')->map(function ($group) {
                $member = clone $group->first()->user;
                $member->monthly_diamond_received = (int) $group->sum('achieved_diamond');
                $member->month = $group->first()->month;
                $member->year = $group->first()->year;

                return $member;
            })->sortByDesc('monthly_diamond_received')->values();
            $totalDiamond = $data->sum('monthly_diamond_received');
            $perPage = 15;                 // Number of items per page
            $page    = request('page', 1); // Get the current page number from the request, default to 1
            $paginatedData   = new \Illuminate\Pagination\LengthAwarePaginator($data->forPage((int) $page, $perPage)->values(), $data->count(), $perPage, (int) $page, ['path' => request()->url(), 'pageName' => 'page']);
        }
        $transformedData = AgencyCurrentMonthResource::collection($paginatedData);

        $totalusd = $this->userSalaryRepository->getSumByMonthAndYear($agencyId, $month, $year, 'earning_usd');

        // the owner's total is the agency's closed salary row (a level's share of the hosts' dollars was computed here and thrown away)
        $agencySalary = $this->agencySalaryRepository->findByMonthAndYear($agencyId, $month, $year);
        $total = $agencySalary?->earning_usd ?? 0;
        $responseData = [
            'sum'             => $totalDiamond ?: 0,
            'sum_usd' => $totalusd ?: 0, // 'owner_usd' => $current?:0,
            'Total_owner_usd' => $total ?: 0,
            'users' => $transformedData ?: 0,

        ];
        return $responseData;
    }

    public function filter($keyword)
    {
        $agencies = $this->agencyRepository->getAgencyByFilter($keyword);

        $agencyManager = app(\Modules\AgencyApp\Services\AgencyUsers::class)->getAgencyManagerByFilter($keyword);
        return [$agencies, $agencyManager];
    }

    // All target tiers for the host "targets" screen (arrow from the host center).
    // dollar_value is computed here from the tier's host share % (Target->usd) so the
    // % and diamond->USD rate never reach the client. achieved = host crossed the
    // tier's diamond threshold this month.
    public function allTargets($user)
    {
        // achievedDiamonds is now the shared engine figure, not the raw
        // counter (fifth adversarial review, third pass, 2026-09-24,
        // HIGH-3): reading monthly_diamond_received directly used to mark a
        // tier "achieved" here on diamonds a ladder change (or a unit-system
        // switch) had already reset past for payment - this screen said
        // "achieved" on a tier the engine had already stopped paying.
        $periodType = AgencyTargetPeriod::type();
        [$periodStart, $periodEnd] = AgencyTargetPeriod::bounds();
        [$month, $year] = AgencyTargetPeriod::filedMonth($periodStart);

        $achievedDiamonds = \Modules\AgencyApp\Services\Earnings\HostEarningsService::netDiamondsForWindow(
            $user,
            $periodType,
            (int) $month,
            (int) $year,
            $periodStart,
            $periodEnd
        );

        return app(\Modules\AgencyApp\Contracts\TargetLadder::class)->levels()
            ->sortBy('level')
            ->values()
            ->map(fn($target) => [
                'level'        => $target->level,
                'diamonds'     => (float) $target->diamonds,
                'dollar_value' => $this->hostAmountOf($target),
                'hours'        => $target->hours,
                'days'         => $target->days,
                'moment'       => $target->moment,
                'reel'         => $target->reel,
                'achieved'     => $achievedDiamonds >= (float) $target->diamonds,
            ])
            ->values();
    }

    public function dataAgency()
    {
        $user = $this->get_user(request());
        if (!$user)  throw new Exception(__('agencyapp::api.user_not_found'));

        if (!$user->ownAgency)  throw new Exception(__('agencyapp::api.user_has_no_agency'));
        $agency = $this->agencyRepository->findById($user->agency_id);
        $userIds    = $this->agencyRepository->userMembers($agency);

        [$diamonds, $days, $hours, $visitors, $follows, $friends] = $this->details($userIds);

        // every member is a host (a member's label is never 0; a stored 5 is no role)
        $hosts = $agency->members;
        if (request('host_id')) {
            $hosts = $hosts->where('id', request('host_id'));
        }
        $AllHosts = AgencyHostResource::collection($hosts);
        $monthlyHost = app(\Modules\AgencyApp\Services\AgencyUsers::class)->getUsersByJoinAgency($agency->id);
        $month_hosts = AgencyMonthlyHostResource::collection($monthlyHost);
        $totalSalary = $agency->salary;
        $last_salary = $agency->last_month_salary;
        // THIS agency's rows of the current month, earning minus cut. It used to be `$agency->agencySalary->sum(...)`: agencySalary is a hasOne, so
        // that is a sum() on the loaded MODEL, which Model::__call turns into a fresh query on the whole table (this agency's other months and every
        // other agency's rows added together, #515). The month and year are the ones the relation filters on.
        $current_salary = \Modules\AgencyApp\Entities\AgencyTargetEarning::query()
            ->where('agency_id', $agency->id)
            ->where('month', now()->month)
            ->where('year', now()->year)
            ->sum(\DB::raw('earning_usd - cut_amount'));

        $total_hosts_achieve = $this->userSalaryRepository->sum($hosts->pluck("id")->toArray(), 'earning_usd');

        $total_hosts_percentages = $this->userSalaryRepository->sum($hosts->pluck("id")->toArray(), 'agency_earning_usd');

        return [
            'id'                =>  $agency->id,
            'name'              =>  $agency->name,
            'notice'            =>  $agency->notice,
            'status'            =>  $agency->status,
            'phone'             =>  $agency->phone,
            'url'               =>  $agency->url,
            'img'               =>  $agency->img,
            'contents'          =>  $agency->contents,
            'diamonds'          =>  $diamonds,
            'hours'             =>  $hours,
            'days'              =>  $days,
            'visitors'          =>  $visitors,
            'friends'           =>  $friends,
            'follows'           =>  $follows,
            'total_profit'      =>  $agency->getTotalSalaryAgency(),
            'total_target_earning'    =>  $totalSalary,
            'last_month_target_earning' =>  $last_salary,
            'current_target_earning'  =>  $current_salary,
            'host_target_earning'     =>  $total_hosts_achieve,
            // old names, next to the new ones: an older published build read them (phase 4 review)
            'total_salary'      =>  $totalSalary, // legacy-alias
            'last_salary'       =>  $last_salary, // legacy-alias
            'current_salary'    =>  $current_salary, // legacy-alias
            'host_sallary'      =>  $total_hosts_achieve, // legacy-alias
            'host_percentage'    =>  $total_hosts_percentages,
            'hosts'             =>  $AllHosts,
            'monthly_hosts'     =>  $month_hosts,
        ];
    }

    public function allAgencyCharged($id)
    {
        return $this->shippingAgencyRepository->getChargeAgency($id);
    }

    /**
     * The caller, or - for a platform admin only - whoever they name in
     * user_id. This is the entry gate of agency-data, host-daily-report and the
     * host-agency-edit WRITE, so the admin test decides who can read and rename
     * a stranger's agency.
     */
    public function get_user($request)
    {
        if ($request->user_id) {
            return $this->isAppAdmin($request->user())
                ? $this->userRepository->findById($request->user_id)
                : null;
        }

        return $this->userRepository->findById($request->user()?->id);
    }

    public function show($id)
    {
        return $this->agencyRepository->findOrFail($id);
    }
}
