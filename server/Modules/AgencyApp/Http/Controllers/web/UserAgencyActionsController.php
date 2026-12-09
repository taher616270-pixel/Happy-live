<?php

namespace Modules\AgencyApp\Http\Controllers\web;

use App\Admin\Controllers\MainController;
use Modules\AgencyApp\Entities\Agency;
use App\Models\User;
use Modules\AgencyApp\Entities\UsersJoinedAgency;
use Encore\Admin\Facades\Admin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Services\Agencies\HostTermCloser;
use Modules\AgencyApp\Support\Roles\AgencyMembershipRefused;
use Modules\AgencyApp\Support\Roles\HostAgencyRules;
use Modules\AgencyApp\Support\Roles\UserRoles;

/**
 * The two agency actions of a user's profile (kick from the agency, move to another agency). They were
 * App\Admin\Controllers\UserController::kickAgency()/changeAgency() (#1241 A4-1), moved here with their guards unchanged:
 * the users screen's own grant ('<prefix>users') or the platform administrator, nothing else gates these routes
 * (EnforceResourcePermission covers store/update/destroy only), so the check lives in the action.
 */
class UserAgencyActionsController extends MainController
{
    public $permission_name = 'users';

    private function abortUnlessGranted(string $prefix): void
    {
        if (! Admin::user()->can($prefix . $this->permission_name) && ! Admin::user()->can('*')) {
            abort(403);
        }
    }

    /**
     * Kick user from agency (profile action)
     */
    public function kickAgency($id)
    {
        $this->abortUnlessGranted('kick-agency-switch-');

        $user = User::findOrFail($id);

        if (app(\Modules\AgencyApp\Support\Agencies\AgencyMembership::class)->isOwnerOfAgency($user)) {
            return response()->json(['status' => false, 'message' => __('This user is the agency owner and cannot be deleted')], 422);
        }

        try {
            // a panel account takes a host out of an agency of its reach only (Mariam 11-16)
            \Modules\AgencyApp\Support\Agencies\PanelHostRemoval::assertInReach($user);
            app(\Modules\AgencyApp\Support\Agencies\AgencyMembership::class)->kickUserFromAgency($user);
        } catch (AgencyMembershipRefused $refused) {
            return response()->json(['status' => false, 'message' => $refused->getMessage()], 422);
        }

        return response()->json(['status' => true, 'message' => __('agencyapp::dashboard.successful')]);
    }

    /**
     * Change user agency (profile action)
     */
    public function changeAgency($id, Request $request)
    {
        $this->abortUnlessGranted('chang-agency-switch-');

        $request->validate([
            'agency_id' => 'required|exists:agencies,id',
        ]);

        $user = User::findOrFail($id);

        $agencyOwner = Agency::where('owner_id', $id)
            ->orWhere('app_owner_id', $id)
            ->exists();

        if ($agencyOwner) {
            return response()->json(['status' => false, 'message' => __('This user is the agency owner and cannot be deleted')], 422);
        }

        return DB::transaction(function () use ($user, $request) {
            // the owner of a live host agency is a host in it and moves to no other (owner 11-14), whatever the check above reads
            try {
                HostAgencyRules::assertMayBeHostIn((int) $user->id, (int) $request->agency_id);
            } catch (AgencyMembershipRefused $refused) {
                return response()->json(['status' => false, 'message' => $refused->getMessage()], 422);
            }
            $oldAgencyId = $user->agency_id;

            HostTermCloser::finishThisMonthsEarnings($user, $oldAgencyId, \Modules\AgencyApp\Entities\UserTargetEarning::CLOSED_BY_TRANSFERRED); // moved to another agency: the window goes on there
            HostTermCloser::closeGiftLogsAndJobs($user, $oldAgencyId);
            HostTermCloser::closePreviousJoinByAdmin($user, $oldAgencyId);

            // Create new join record
            UsersJoinedAgency::create([
                'user_id' => $user->id,
                'agency_id' => $request->agency_id,
                'type' => 2,
                'join_date' => now(),
                'status' => 'Joined',
            ]);

            $user->agency_id = $request->agency_id;
            $user->save();
            UserRoles::syncModel($user);

            return response()->json(['status' => true, 'message' => __('agencyapp::dashboard.successful')]);
        });
    }
}
