<?php

namespace Modules\Moment\Http\Controllers;

use App\Helpers\Common;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Moment\Entities\Moment;
use Illuminate\Support\Facades\Auth;
use Modules\Moment\Http\Services\MomentService;
use Modules\Moment\Http\Services\MomentLikesService;
use Modules\Moment\Transformers\MomentlikesResource;

class MomentUserLikesController extends Controller
{

    public $momentLikesService;
    public $momentsService;

    public function __construct(MomentService $momentsService, MomentLikesService $momentLikesService) {
        $this->momentsService        = $momentsService;
        $this->momentLikesService = $momentLikesService;
    }
    public function index($moment_id)
    {
        $moment = Moment::where('id',$moment_id)->first();

        if (!$moment){
            return Common::apiResponse(0, 'Moment not founded', [], 402);
        }

        $paginateLikes = $this->momentLikesService->showLikes($moment);
        $data =  MomentlikesResource::collection($paginateLikes);

        return Common::apiResponse(1, 'successful', $data, 200);

    }

    public function store($moment_id, Request $request)
    {
        $user = Auth::user();
        try {
            $moment =  Moment::findOrFail($moment_id);
        } catch (\Exception $e) {
            $moment = null;
        }
        if ($moment == null){
            return Common::apiResponse(0, 'Moment not founded', [], 402);
        }

        $add =  $this->momentLikesService->likeOrUnLike( $moment, $user);
        if ($add == 'Like'){
            app(\Modules\Moment\Services\MomentNotifier::class)->like($moment, $user);
        }

        return Common::apiResponse(1, 'success', [], 200);
    }

}
