<?php

namespace Modules\AgencyApp\Http\Controllers\Api\V2\Dashboard;

use Exception;
use App\Helpers\Common;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\AgencyApp\Services\Domain\AgencyHostInviteService;
use Modules\AgencyApp\Transformers\AgencyInvitationResource;


class AgencyHostInviteController extends Controller
{
    protected $agencyHostInviteService;

    public function __construct(AgencyHostInviteService $agencyHostInviteService)
    {
        $this->agencyHostInviteService = $agencyHostInviteService;
    }

    public function invite_user_to_hostAgency(Request $request)
    {
        if (!$request->user_id2) {
            // voice-room/meow-live-backend#197: 423 landed in $data, never on
            // the wire as a status, and isn't one of the codes the app's
            // NetworkExceptions switch reads the real message for. 422
            // matches every other "missing required input" branch in this
            // codebase (see actionInvitation() below).
            return Common::apiResponse(0, __('agencyapp::api.user_required'), null, 422);
        }

        try {
            $this->agencyHostInviteService->inviteAgency($request);
        } catch (Exception $e) {
            $message = $this->inviteFailureMessage($e, 'AgencyHostInviteController: request failed');
            return Common::apiResponse(false, $message, null, 407);
        }
        return Common::apiResponse(1, __('agencyapp::api.invitation_sent'), [],  200);
    }

    public function agencyHostInvitation(Request $request)
    {
        try {
            $invitations =   $this->agencyHostInviteService->hostInvitation($request);
        } catch (Exception $e) {
            $message = $this->inviteFailureMessage($e, 'AgencyHostInviteController: request failed');
            return Common::apiResponse(false, $message, null, 407);
        }
        return Common::apiResponse(1, '', AgencyInvitationResource::collection($invitations),  200);
    }

    public function actionInvitation(Request $request)
    {
        if (!$request->invite_id || !$request->status) {
            return Common::apiResponse(0, __('agencyapp::api.data_incomplete'), null, 422);
        }
        try {
            $this->agencyHostInviteService->inviteAction($request);
        } catch (Exception $e) {
            $message = $this->inviteFailureMessage($e, 'AgencyHostInviteController: request failed');
            return Common::apiResponse(false, $message, null, 407);
        }
        return Common::apiResponse(1, __('agencyapp::api.updated_successfully'), [],  200);
    }

    /**
     * #380: AgencyHostInviteService's own refusals are all a bare \Exception
     * with a fixed, safe, translated message, and so is the membership's
     * refusal (AgencyMembershipRefused: the owner of a host agency accepting
     * another's invitation). Anything else (a QueryException, ...) is internal.
     */
    private function inviteFailureMessage(\Throwable $e, string $operation): string
    {
        if ($e instanceof \Modules\AgencyApp\Support\Roles\AgencyMembershipRefused) {
            return $e->getMessage();
        }
        // a plain \Exception's words, or a ValidationException's first error (Salim 11-17)
        $safe = \App\Support\Errors\SafeRefusal::message($e);
        if ($safe !== null) {
            return $safe;
        }

        \Log::error($operation, [
            'class' => get_class($e),
            'error' => $e->getMessage(),
        ]);

        return __('api_responses.something_went_wrong');
    }
}
