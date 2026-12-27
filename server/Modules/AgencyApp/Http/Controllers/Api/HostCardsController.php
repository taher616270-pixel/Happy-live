<?php

namespace Modules\AgencyApp\Http\Controllers\Api;

use Modules\Gifts\Support\GiftLedger\GiftLedger;
use App\Domain\Repositories\UserRepository;
use App\Helpers\Common;
use App\Helpers\UserCommon;
use App\Http\Controllers\Controller;
use Modules\AgencyApp\Entities\Agency;
use Modules\AgencyApp\Entities\UserTargetEarning;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * The host's time card and the agency owner's information card (U3, wave 6: these were HomeController::getTimes +
 * HomeService::totalHours and UserController::user_agency_information in the base). Same uris, names and middleware as before
 * (routes: Routes/api.php).
 */
class HostCardsController extends Controller
{
    public function __construct(
        private readonly UserRepository $userRepository,
        private readonly GiftLedger $gifts,
    ) {
    }

    public function getTimes(Request $request)
    {

        $userId = $request->user_id ?: Auth::id();


        [$user, $diamonds, $days, $type, $totalTime, $today] = $this->totalHours($request, $userId);

        return Common::apiResponse(
            1,
            '',
            [
                'diamonds' => (int)$diamonds ?: 0,
                'days'     => (int)$days ?: 0,
                'hours'    => $totalTime ?: 0,
                'today'    => $today,
                'user_extras' => \Modules\AgencyApp\Support\HostCardStatistics::forUser($user->id, $type, true) ?? new \stdClass(),
            ],
            200
        );
    }

    private function totalHours($request, $userId): array
    {
        $user  = $this->userRepository->findById($userId);
        $today = false;

        if ($request->time == 'today') {

            $userHours = app(\Modules\AgencyApp\Support\MicHours::class)->hoursToday((int) $userId);
            $totalTime = \App\Services\MiscHelperService::totalTime($userHours);


            $days = $user->today_days;
            if ($days >= 1) {
                $today = true;
            }
            $diamonds = $this->gifts->receivedObtainToday((int) $userId);
            $type = 0;
        } elseif ($request->time == 'month') {
            $userHours = app(\Modules\AgencyApp\Support\MicHours::class)->hoursInMonth((int) $userId, (int) now()->year, (int) now()->month);
            $totalTime = \App\Services\MiscHelperService::totalTime($userHours);

            $days = $user->monthly_days + $user->today_days;
            $diamonds =  $user->user_diamond; // userDiamond
            $type = 1;
        } else {
            $userHours = app(\Modules\AgencyApp\Support\MicHours::class)->hoursTotal((int) $userId);
            $totalTime = \App\Services\MiscHelperService::totalTime($userHours);
            $days = $user->total_days + $user->today_days;
            $diamonds = $user->total_diamond_received;
            $type = 3;
        }

        return [$user, $diamonds, $days, $type, $totalTime, $today];
    }

    public function agencyInformation()
    {
        // no month is every month (the totals below): only a sent value that is not one is refused (Mariam 11-21)
        if (! \Modules\AgencyApp\Support\TargetMonth::sentAreMonths(\request()->input('year'), \request()->input('month'))) {
            return Common::apiResponse(0, __('validation.integer', ['attribute' => 'year / month']), null, 422);
        }
        $user   =   Auth::user();
        $month  =   \request('month');
        $year  =   \request('year');

        // Use withCount instead of loading full collections (fixes N+1)
        $agency = Agency::query()
            ->with(['owner.profile'])
            ->where('app_owner_id', $user->id)
            ->withCount(['joinRequests', 'members'])
            ->first();
        if (!$agency) return Common::apiResponse(0, __("agencyapp::api_responses.u_not_owner_agncy"), []);
        $total_host_target = UserTargetEarning::where('user_agency_id', $agency->id);

        if ($month != null && $year != null) {
            $total_host_target = $total_host_target->where('month', $month)
                ->where('year', $year);
        }
        $total_host_target = $total_host_target->sum('earning_usd');
        $owner =       $agency->owner;
        $owner->avatar = $agency->owner->avatar;
        $data = [
            'id'                => $agency->id,
            'name'              => $agency->name,
            'image'             => $agency->img,
            'pio'               => $agency->contents,
            'num_of_hosts'      => $agency->members_count,
            'total_target_earning' => $total_host_target,
            'total_salary'      => $total_host_target, // legacy-alias: an older published build read this name (phase 4 review)
            'agency_target'     => $agency->getSalary($month, $year),
            'number_request'              => $agency->join_requests_count,
            'owner' => $owner
        ];
        return Common::apiResponse(1, '', $data);
    }
}
