<?php

namespace Modules\GamesUtd\Http\Controllers;

use App\Helpers\Common;
use Illuminate\Http\Request;
use Modules\GamesUtd\Services\AllGameService;
use App\Http\Controllers\Controller;

class AllGameController extends Controller
{
    protected $allGameService;

    public function __construct(AllGameService $allGameService)
    {
        $this->allGameService = $allGameService;
    }

    public function catalogue()
    {
        $data = $this->allGameService->getCatalogue();
        return Common::apiResponse(1, '', $data);
    }

    public function updateGame(Request $request)
    {
        $result = $this->allGameService->updateGame($request->game_id, $request->user());
        return Common::apiResponse($result['status'], $result['message'], $result['code']);
    }
}
