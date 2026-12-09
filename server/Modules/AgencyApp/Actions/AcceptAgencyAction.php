<?php

namespace Modules\AgencyApp\Actions;


use Modules\AgencyApp\Entities\Agency;
use App\Models\User;
use Modules\AgencyApp\Notifications\AcceptAgency;
use Encore\Admin\Actions\RowAction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\AgencyApp\Entities\AdditionalInfo;
use App\Admin\Actions\Concerns\AnnouncesAfterCommit;

class AcceptAgencyAction extends RowAction
{
    use AnnouncesAfterCommit;
    use Concerns\ScopesAgencyActions;

    /**
     * Spelled exactly as PermissionTypeSeeder builds it: an `additional` entry
     * of the `request-agencies` key becomes {extra}-{key}. The dead
     * 'browse-' . 'accept-agency' concatenation this panel used to check has no
     * row at all and therefore gated nothing.
     */
    private const PERMISSION = 'accept-agency-request-agencies';

    public $name;

    public $id;

    public function __construct($id = 0)
    {
        $this->name = __("agencyapp::dashboard.acceptAgency");
        $this->id = $id;
        parent::__construct();
    }
    /**
     * The row laravel-admin resolved from `_key`. This is the fast path only --
     * _handle_action_ bypasses the controller guards, and handle() reads its own
     * id out of the request body, so the check that counts is the one there.
     */
    public function authorize($user, $model = null): bool
    {
        return $this->agencyRequestInScope($user, $model);
    }

    /**
     * @throws ValidationException
     */
    public function handle(Model $model, Request $request)
    {
        $agency = Agency::find($request->id);

        // retrieveModel() finds the row withTrashed(), Agency::find() does not.
        // Two admins on the same grid therefore used to make the second click
        // dereference null and answer a 500: the grid is a snapshot, and this
        // action is reached with whatever id the client sends.
        if (!$agency) {
            return $this->response()->error(__('agency not found'))->refresh();
        }

        // Checked HERE, not only in authorize(). laravel-admin resolves the row
        // for authorize() from `_key`, and this method decides whatever is in
        // `id` -- two separate fields of the same client-supplied body. A
        // reviewer could therefore have an application they may touch
        // authorised while an application they may not was the one decided.
        //
        // Refusing is the half that costs: $agency->delete() soft-deletes the
        // row and fires AgencyObserver::deleted(), which drops the join
        // requests, detaches the owner and kicks every member. Until this check
        // existed, any signed-in reviewer could do that to any agency on the
        // platform by editing one number.
        $actor = \Encore\Admin\Facades\Admin::user();

        if (!$this->agencyRequestInScope($actor, $agency)) {
            return $this->response()->error(__('admin.deny'))->refresh();
        }

        // Tenancy answers "whose application is this?"; it never answered "may
        // this account decide applications at all?". Nothing else did either:
        // this action is reached through POST _handle_action_
        // (Encore\Admin\Controllers\HandleController::handleAction), which
        // resolves the action class out of the request body and never touches
        // the controller that drew the button -- so $permission_name on
        // RequestAgencyController gates nothing here, and wrapping the grid
        // button in an if() only hides a button whose endpoint stays open.
        // handle() is the one choke point.
        //
        // can() already passes administrators and '*' holders
        // (HasPermissions::can), so the shared main-admin panel is unaffected
        // and no wildcard branch is needed here.
        //
        // $actor cannot be null past the scope check: agencyRequestInScope()
        // returns false for a null user.
        if (!$actor->can(self::PERMISSION)) {
            return $this->response()->error(__('admin.deny'))->refresh();
        }

        $user = User::find($agency->app_owner_id);
        // Read before the writes, and with ?->, because an agency reached by id
        // alone need not carry a request row.
        $gmail = $agency->additionalInfo?->gmail;

        // The mail used to sit between changeUserAgency() and
        // app(\Modules\AgencyApp\Services\AgencyNotifier::class)->acceptRequestAgency(), with no transaction around
        // any of it. A dead SMTP host committed agencies.status = 1 and
        // additional_infos.status = 1, answered the admin {"status":false}, and
        // told the applicant nothing at all -- not the mail and not the in-app
        // message, because the in-app call stood behind the mail. Re-deciding
        // could not repair it: the pending grid selects agencies.status = 0 AND
        // additional_infos.status = 0 (RequestAgencyController::grid()), so the
        // row was already gone from the screen that carries this button.
        //
        // Nothing about accepting is optional, so all of it is one unit and the
        // telling happens after it is settled.
        DB::transaction(function () use ($agency, $user) {
            $agency->status = 1;
            $agency->save();

            AdditionalInfo::where('agency_id', $agency->id)->update(['status' => 1]);

            app(\Modules\AgencyApp\Support\Agencies\AgencyMembership::class)->changeUserAgency($user, $agency->id, 2);
        });

        //  \App\Services\MiscHelperService::createUserAdmin($agency->app_owner_id);
        // Tell everyone about a decision that is already committed, through the
        // one helper that guarantees a failed announcement cannot answer the
        // admin. This file used to carry its own private copy of that helper;
        // App\Admin\Actions\Concerns\AnnouncesAfterCommit is where it lives
        // now, shared with the charge, dedicate and ban screens that had the
        // same defect.
        //
        // Ids only in the closure: it is serialized onto the queue.
        $agencyId = $agency->id;
        $ownerId = $agency->app_owner_id;

        $this->mailAfterCommit('agency acceptance', ['agency_id' => $agencyId], $gmail, new AcceptAgency());

        $this->announceAfterCommit('agency acceptance', ['agency_id' => $agencyId], function () use ($ownerId) {
            $user = User::find($ownerId);

            // An agency reached by id alone need not still have an owner.
            if ($user) {
                app(\Modules\AgencyApp\Services\AgencyNotifier::class)->acceptRequestAgency($user);
            }
        });

        return $this->response()->success('success')->refresh();
    }

    public function form()
    {
        $this->hidden('id', __('id'))->value($this->id);
    }

    public function html()
    {
        return '<a href="javascript:void(0);" onclick="pu(' . $this->id . ')"  ></a>
<script>
function pu(val) {

  $("#vid").val(val)
}
</script>
';
    }

}
