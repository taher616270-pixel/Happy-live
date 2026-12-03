<?php

namespace Modules\Moment\Http\Controllers;

use App\Models\User;
use App\Helpers\Common;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Moment\Entities\Moment;
use Illuminate\Support\Facades\Auth;
use Modules\Moment\Entities\MomentCommint;
use Modules\Moment\Http\Services\MomentService;
use Modules\Moment\Http\Services\MomentCommentsService;
use Modules\Moment\Transformers\MomentCommmintResource;

class MomentUserCommentController extends Controller
{

    public $momentCommentsService;
    public $momentsService;

    public function __construct(MomentService $momentsService, MomentCommentsService $momentCommentsService) {
        $this->momentsService        = $momentsService;
        $this->momentCommentsService = $momentCommentsService;
    }
    public function index($moment_id)
    {
        $moment = Moment::where('id',$moment_id)->first();
        if (!$moment){
            return Common::apiResponse(0, 'Moment not founded', [], 402);
        }

        $paginateComments = $this->momentCommentsService->showComments($moment);
        $data =  MomentCommmintResource::collection($paginateComments);

        return Common::apiResponse(1, 'successful', $data, 200);
    }

    public function store($moment_id ,Request $request )
    {
        try {
            $moment = Moment::findOrFail($moment_id);
        } catch (\Exception $e) {
            $moment = null;
        }
        if ($moment == null){
            return Common::apiResponse(0, 'Moment not founded', [], 402);
        }

        $comment =$request->comment;
        $user_id =Auth::id();
         $user = User::find($user_id);
         $created=MomentCommint::create([
            'user_id' => $user_id,
            'comment' => $comment,
            'moment_id' => $moment_id,
         ]);
         if (!$created) {

            return Common::apiResponse(0, 'try_again');
         }
        app(\Modules\Moment\Services\MomentNotifier::class)->comment($moment, $user);

        return Common::apiResponse(1, 'success');

    }

    public function destroy($momentId , $id)
    {

        try {
            $moment = $this->momentsService->findOrFail($momentId);
        } catch (\Exception $e) {
            $moment = null;
        }
        if ($moment == null){
            return Common::apiResponse(0, 'Moment not founded', [], 402);
        }
        try {
            $outcome = $this->momentCommentsService->delete($id, $moment, Auth::id());
            if ($outcome === 'not_found') {
                return Common::apiResponse(0, 'Comment not found', [], 404);
            }
            if ($outcome === 'forbidden') {
                return Common::apiResponse(0, 'Forbidden', [], 403);
            }
            return Common::apiResponse(1, 'success', [], 200);

        } catch (\Exception $e) {
            return Common::apiResponse(0, 'try later', [], 402);

        }

    }
}
