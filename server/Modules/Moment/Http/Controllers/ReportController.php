<?php

namespace Modules\Moment\Http\Controllers;

use App\Helpers\Common;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Moment\Entities\Moment;
use Modules\Moment\Entities\ReportMoment;

class ReportController extends Controller
{

    public function store(Request $request, $momentId)
    {
        $userId = Auth::id();
        $data = [];
        if (!$request['description']) return Common::apiResponse(false, 'please add description to help owner to remove this moment');
        if (!$request['type']) return Common::apiResponse(false, 'please select type');
        // both go into string(255) columns: longer text (or a list) is a refusal, not a database error
        if (!is_string($request['description']) || !is_string($request['type']) || mb_strlen($request['description']) > 255 || mb_strlen($request['type']) > 255) {
            return Common::apiResponse(false, 'The report text is too long', [], 422);
        }
        $data['description'] = $request['description'];
        $data['type'] = $request['type'];
        $data['moment_id'] = $momentId;
        $data['Reporter_id'] = $userId;
        $moment= Moment::where('id',$data['moment_id'])->first();
        if(!$moment){
            return Common::apiResponse(0, 'Moment not founded', [], 402);
        }
        if ((int) $moment->user_id === (int) $userId) {
            return Common::apiResponse(false, 'You cannot report your own moment', [], 422);
        }
        $data['Reported_id'] = $moment->user_id;

        $is_set_report = ReportMoment::where('moment_id',$data['moment_id'])->where('Reported_id',$data['Reported_id'])->where('Reporter_id',$data['Reporter_id'])->first();
        if($is_set_report){
            return Common::apiResponse(0, 'You already reported it', [], 402);

        }

        $user= User::withoutProfileAppends()->where('id',$data['Reported_id'])->first();
          if(!$user){
            return Common::apiResponse(0, 'user not found', [], 402);

        }
        $data['Reported_id'] = $user->id;

        ReportMoment::create($data);
        return Common::apiResponse(1, 'successful','', 200);

    }

}
