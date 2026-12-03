<?php

namespace Modules\Moment\Http\Controllers;

use App\Helpers\Common;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Moment\Services\MomentFeed;
use Modules\Moment\Transformers\MomentResource;
use Modules\Moment\Http\Services\MomentService;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Auth\Permission;

class MomentController extends Controller
{
    public $permission_name = 'report-moment';
    public function __construct(public MomentService $momentService) {}

    public function index(Request $request)
    {
        $type = $request->type;
        $page = $request->get('page', 1);
        $userId = $request->user_id;
        $currentUser = Auth::id();

        $data = $this->momentService->getMomentsByType($type, $userId, $page, $currentUser);
        if ($data && (int) $type === 1) {
            app(MomentFeed::class)->decorate($data->getCollection(), (int) $currentUser);
        }

        if (!$data) {
            return Common::apiResponse(1, 'Please select a valid type', '', 200);
        }

        return Common::apiResponse(1, '', MomentResource::collection($data), 200);
    }

    public function store(Request $request)
    {
        $contacts = $request->contacts ?? '';
        // Delegate to the service layer
        $result = $this->momentService->createMoment($contacts, $request);

        // Format and return response
        return Common::apiResponse($result['success'], $result['message']);
    }

    public function destroy($id)
    {
        $result = $this->momentService->deleteMomentById($id);

        // Return the response
        return Common::apiResponse($result['success'] ? 1 : 0, $result['message'], null, $result['status']);
    }

    public function recordView($id)
    {
        app(MomentFeed::class)->recordView((int) $id, (int) Auth::id());
        return Common::apiResponse(1, 'success');
    }

    public function recordShare($id)
    {
        if (! app(MomentFeed::class)->recordShare((int) $id, (int) Auth::id())) {
            return Common::apiResponse(0, __('api_responses.not_found'), null, 404);
        }

        return Common::apiResponse(1, 'success');
    }

    public function destroy_dash($moment_id, $id)
    {
        // 403, not Permission::check(): that one exits the process inside Pjax, so the refusal could not be tested and Pjax callers saw no status
        $actor = Admin::user();
        abort_unless($actor && ($actor->can('*') || $actor->can('delete-' . $this->permission_name)), 403, trans('admin.deny'));
        $result = $this->momentService->deleteMomentAndReport($moment_id, $id);

        // Check result and return the appropriate response
        if (!$result['success']) {
            return redirect()->back()->with('error', $result['message']);
        }

        return redirect()->back();
    }
}
