<?php

namespace Modules\AgencyApp\Http\Controllers\Api;

use App\Helpers\Common;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Wallet\Support\DiamondStatisticsSources;

/** The diamond tab of the wallet screen: the rows the features registered (the live gifts, the moments), with their total. */
class DiamondStatisticController extends Controller
{
    public function diamondsStatistic(Request $request)
    {
        $tab = DiamondStatisticsSources::page($request->type, $request->user()->id, $request->startDate, $request->endDate, $request->perPage, $request->page);

        return Common::apiResponse(true, '', ['total_diamonds' => $tab['total'], 'list' => $tab['list']], 200, null, 'list');
    }
}
