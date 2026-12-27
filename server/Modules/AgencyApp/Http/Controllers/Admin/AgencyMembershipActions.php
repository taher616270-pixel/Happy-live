<?php

namespace Modules\AgencyApp\Http\Controllers\Admin;

use Modules\AgencyApp\Actions\ChangeUsersAgencyAction;
use Modules\AgencyApp\Http\Controllers\Admin\Concerns\AgencyPortalTrait;
use App\Admin\Presenters\UserPresenter;
use App\Helpers\Common;
use Modules\AgencyApp\Entities\Agency;
use Modules\AgencyApp\Entities\AgencyFreezeHistory;
use Modules\AgencyApp\Entities\AgencyJoinRequest;
use Modules\AgencyApp\Entities\AgencyTargetEarning;
use Modules\AgencyApp\Entities\AgencyUserJob;
use Modules\PaymentGateways\Entities\ShippingAgency;
use App\Models\User;
use Modules\AgencyApp\Entities\UserTargetEarning;
use Modules\AgencyApp\Entities\UsersJoinedAgency;
use Modules\AgencyApp\Observers\AgencyObserver;
use Modules\AgencyApp\Services\Earnings\AgencyTargetPeriod;
use Carbon\Carbon;
use Encore\Admin\Auth\Permission;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Form;
use Encore\Admin\Grid;
use Encore\Admin\Layout\Content;
use Encore\Admin\Show;
use Illuminate\Http\Request as req;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;
use App\Admin\Controllers\MainController;

/** the panel's join and kick actions on an agency (the agencies split, card 9: moved verbatim out of AgencyController) */
trait AgencyMembershipActions
{
    // addFooter()/response() dropped (#348) - byte-identical to
    // AgencyPortalTrait's copies, inherited from there now.

    public function acceptJoin($id)
    {
        if (! Admin::user()->can('*')) {
            Permission::check('change-users-agency-switch-' . $this->permission_name);
        }

        $agencyJoinRequest = AgencyJoinRequest::where('id', $id)->with('user', 'agency')->first();
        if (!$agencyJoinRequest) response()->json([
            'status' => false,
            'message' => __('Not found')
        ], 404);
        $user = $agencyJoinRequest->user;

        if (!$user) return response()->json([
            'status' => false,
            'message' => __(' user Not found')
        ], 404);
        $agency = $agencyJoinRequest->agency;
        if (!$agency) return response()->json([
            'status' => false,
            'message' => __(' agency Not found')
        ], 404);
        if ($user->agency_id) return response()->json([
            'status' => false,
            'message' => __('user joined agency before')
        ], 404);
        $agencyJoinRequest->status = 1;
        $agencyJoinRequest->save();

        app(\Modules\AgencyApp\Support\Agencies\AgencyMembership::class)->changeUserAgency($user, $agencyJoinRequest->agency_id, 1);
        $checkAgencyUser = UsersJoinedAgency::where('user_id', $user->id)->where('agency_id', $agency->id)->where('leave_date', null)->exists();
        if (!$checkAgencyUser) {
            $joinAgencyData = [
                'user_id' =>  $user->id,
                'agency_id' => $agency->id,
                'type' => 2,
                'join_date' => now(),
                'status' => 'Joined',
            ];
            UsersJoinedAgency::create($joinAgencyData);
        }
        // add vip to user
        // UserCommon::userVip($user,'acceptJoin');
        app(\Modules\AgencyApp\Services\AgencyNotifier::class)->acceptAgencyApp($agency, $user);

        return  response()->json([
            'status' => true,
            'message' => __('Joined successfully')
        ]);
    }

    public function adminAgency($id)
    {
        if (! Admin::user()->can('*')) {
            Permission::check('change-users-agency-switch-' . $this->permission_name);
        }
        $user = User::Find($id);
        $admin =  AgencyUserJob::where('user_id', $user->id)->where('agency_id', $user->agency_id)->where('type', 'requestManger')->first();
        if ($admin) {
            $admin->delete();
            Cache::forget('agency_' . $user->agency_id . '_v2');
            return response()->json([
                'status' => true,
                'message' => __('Admin role removed from this agency')
            ]);
        }
        $data = [
            'agency_id' => $user->agency_id,
            'user_id' => $user->id,
            'type' => "requestManger",
        ];
        AgencyUserJob::create($data);
        Cache::forget('agency_' . $user->agency_id . '_v2');
        return response()->json([
            'status' => true,
            'message' => __('done')
        ]);
    }

    public function kickFromAgency($id)
    {
        if (! Admin::user()->can('*')) {
            Permission::check('change-users-agency-switch-' . $this->permission_name);
        }
        $user = User::findOrFail($id);

        $isOwner = Agency::where('id', $user->agency_id)
            ->where('app_owner_id', $user->id)
            ->exists();

        if ($isOwner) {
            return response()->json([
                'status' => false,
                'message' => __('Cannot remove the owner of the agency'),
            ], 403);
        }
        // kickUserFromAgency zeroes agency_id (the label follows the roles), removes the 'host'
        // milestone and invalidates the agency's caches under the agency id it
        // resolved before the reset.
        // a panel account takes a host out of an agency of its reach only (Mariam 11-16: the exit settles the agency and moves the progress)
        try {
            \Modules\AgencyApp\Support\Agencies\PanelHostRemoval::assertInReach($user);
            app(\Modules\AgencyApp\Support\Agencies\AgencyMembership::class)->kickUserFromAgency($user, 0);
        } catch (\Modules\AgencyApp\Support\Roles\AgencyMembershipRefused $refused) {
            return response()->json(['status' => false, 'message' => $refused->getMessage()], 403);
        }
        return response()->json([
            'status' => true,
            'message' => __('done')
        ]);
    }

    public function rejectJoin($id)
    {
        if (! Admin::user()->can('*')) {
            Permission::check('change-users-agency-switch-' . $this->permission_name);
        }
        $agencyJoinRequest = AgencyJoinRequest::where('id', $id)->with('user')->first();
        if (!$agencyJoinRequest) return response()->json([
            'status' => false,
            'message' => __('Not found')
        ], 404);

        $agencyJoinRequest->status = 2;
        $agencyJoinRequest->save();

        return response()->json([
            'status' => true,
            'message' => __('Rejected successfully')
        ]);
    }
}
