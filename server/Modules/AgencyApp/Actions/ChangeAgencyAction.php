<?php

namespace Modules\AgencyApp\Actions;

use App\Models\User;
use Modules\AgencyApp\Entities\UsersJoinedAgency;
use Modules\AgencyApp\Entities\Agency;
use Encore\Admin\Admin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Encore\Admin\Actions\RowAction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Modules\AgencyApp\Services\Agencies\HostTermCloser;
use Modules\AgencyApp\Support\Agencies\AgencyMembership;
use Modules\AgencyApp\Support\Roles\AgencyMembershipRefused;

class ChangeAgencyAction extends RowAction
{
    use \Modules\AgencyApp\Actions\Concerns\ScopesAgencyActions;

    /**
     * Runs through the vendor _handle_action_ endpoint, which bypasses the
     * controller guards and trusts client-supplied ids. The sibling action that
     * moves a whole agency's members was scoped after a security review; this
     * one, which moves a single user, was left open — so a bd or region admin
     * could still move a user belonging to an agency outside their tenancy.
     * $model is the grid row (the user); the destination agency is checked
     * again inside handle().
     */
    public function authorize($user, $model): bool
    {
        if (!$user || !$model) {
            return false;
        }

        if ($this->actorIsUnrestricted($user)) {
            return true;
        }

        return $this->agencyInScope($user, Agency::find($model->agency_id));
    }

    public $name;

    public $id;

    /** #463: one shared modal for every row of the grid, not one per row. */
    protected function initInteractor()
    {
        $this->interactor = new \Modules\AgencyApp\Admin\Actions\SharedModalForm($this);
    }

    public function __construct($id = 0)
    {
        $this->name = __("agencyapp::dashboard.changeAgency");
        $this->id = $id;
        parent::__construct();
    }
    /**
     * @throws ValidationException
     */
    public function handle(Model $model, Request $request)
    {
        // #463: the user is the row the handler was invoked for ($model, resolved from the
        // link's data-_key), no longer a hidden `id` field that every row had to carry its own
        // copy of in its own modal. It is the same row authorize() already checked.
        $userId = $model->getKey();

        return DB::transaction(function () use ($request, $userId) {
            $user = User::query()->whereKey($userId)->lockForUpdate()->firstOrFail();
            $oldAgencyId = (int) $user->agency_id;
            $toAgencyId = (int) $request->agency_ids;

            // the button is drawn for a member of an agency only, but the endpoint takes any row: a user in no agency is refused here
            // (a move is no join: that is the join request's or the invitation's)
            if ($oldAgencyId <= 0) {
                throw ValidationException::withMessages(['error' => __('agencyapp::api.user_must_be_in_agency')]);
            }

            // Destination re-checked here, not just in authorize(): the
            // target agency arrives as $request->agency_ids from the client
            // and authorize() only saw where the user is coming from. The
            // sibling action validates both ends the same way. A live host
            // agency only (the model's scope), whoever the actor is.
            $actor = \Encore\Admin\Facades\Admin::user();
            $to = Agency::find($toAgencyId);
            if (! $to || (! $this->actorIsUnrestricted($actor) && ! $this->agencyInScope($actor, $to))) {
                throw ValidationException::withMessages([
                    'error' => __('Agency not found'),
                ]);
            }

            // through the membership (owner 11-14): the owner of a live host agency stays a host in it and is refused with the rule's
            // words; a host who owns a charge agency moves like any other host. It closes the month (moved: the window goes on there) and
            // writes his label; nothing is written before it.
            try {
                app(AgencyMembership::class)->changeUserAgency($user, $toAgencyId, 1);
            } catch (AgencyMembershipRefused $refused) {
                throw ValidationException::withMessages(['error' => $refused->getMessage()]);
            }
            HostTermCloser::closeGiftLogsAndJobs($user, $oldAgencyId);
            HostTermCloser::closePreviousJoinByAdmin($user, $oldAgencyId);

            UsersJoinedAgency::create([
                'user_id'   => $user->id,
                'agency_id' => $toAgencyId,
                'type'      => 2,
                'join_date' => now(),
                'status'    => 'Joined',
            ]);

            return $this->response()->success('success')->refresh();
        });
    }

    public function form()
    {
        $this->select('agency_ids', __('agency id'))->ajax('/admin/search/host-agency', 'id', 'name');
    }

    public function html()
    {
        return '<a href="javascript:void(0);" onclick="pu(' . $this->id . ')"  ></a>
            <script>
            $.fn.modal.Constructor.prototype.enforceFocus = function () {};
            function pu(val) {

              $("#vid").val(val)
            }
            </script>
        ';
    }
}
