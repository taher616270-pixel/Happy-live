<?php

namespace Modules\AgencyApp\Http\Controllers\Api;

use App\Helpers\Common;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\UserPayload;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/** The host's month statistics (GET api/user-statistics): the earnings the agencies keep. Moved as it was from the base UserController and UserService. */
class UserStatisticController extends Controller
{
    public function user_statistic(Request $request)
    {

        $validator = Validator::make($request->all(), [
            'date' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            // Other validation rules...
        ]);

        if ($validator->fails()) {
            return Common::apiResponse(false, 'date format error');
        }
        $user = $request->user();

        try {
            $date = \Carbon\Carbon::parse($request->date);
        } catch (Exception $e) {
        }

        $month = $date?->month ?? now()->month;
        $year = $date?->year ?? now()->year;

        // Read-only: this used to call HostEarningsService::calculateTarget()
        // inline for the current month, which writes user_target_earnings and, through
        // UserEarningsObserver, credits the host's wallet — a GET moving money.
        // The figures below are whatever users:update-salaries /
        // agencies:close-target-window last computed.
        $data = $this->userStatic($user, $month, $year);
        return Common::apiResponse(true, '', $data, 200);
    }

    public function userStatic($user, $month, $year)
    {
        // the earnings the host made this month, kept by the agencies/earnings feature; without it there are none yet
        $earnings = UserPayload::value(null, 'host_earnings', $user, [], ['month' => $month, 'year' => $year]);

        return [
            "total_diamond" => $user->total_diamond_received,
            "total_usd" => floor($earnings['total_usd'] ?? 0),
            "current_total_hour" => $earnings['current_total_hour'] ?? "0 / 0",
            "current_total_day" => $earnings['current_total_day'] ?? "0 / 0",
            "diamond" => $earnings['diamond'] ?? "0 / 0",
        ];
    }
}
