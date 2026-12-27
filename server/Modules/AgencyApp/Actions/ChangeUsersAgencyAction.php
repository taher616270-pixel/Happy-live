<?php

namespace Modules\AgencyApp\Actions;

use Modules\AgencyApp\Entities\AgencyUserJob;
use App\Models\User;
use Modules\AgencyApp\Entities\Agency;
use Encore\Admin\Admin;
use Encore\Admin\Facades\Admin as AdminFacade;
use Illuminate\Http\Request;
use Encore\Admin\Actions\RowAction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\MessageBag;
use Illuminate\Validation\ValidationException;

class ChangeUsersAgencyAction extends RowAction
{
    use \Modules\AgencyApp\Actions\Concerns\ScopesAgencyActions;
    use \App\Admin\Actions\Concerns\PostsToOwnPortal;

    public $name;

    public $id;

    public function __construct($id = 0)
    {
        $this->id = $id;
        $this->name = __("agencyapp::dashboard.changeMemberAgency");
        parent::__construct();
    }

    /**
     * The action runs through the vendor _handle_action_ endpoint, bypassing the
     * controller guards and trusting client-supplied ids. $model is the grid row
     * (the source/old agency); the destination is validated again in handle().
     * Super admins are unrestricted so the shared main-admin panel is unaffected.
     *
     * review (MEDIUM-1): tenancy answers "whose agency is this?", never "may
     * this account move members at all?" - agencyInScope() alone let a
     * region/sub_region account with only browse/edit-agencies (no
     * change-users-agency-switch-* at all) move every member of an in-scope
     * agency, a write that closes salaries, marks GiftLog is_finished and
     * deletes AgencyUserJob rows with no undo. The grid draws this button
     * behind change-users-agency-switch-{agency|agencies}
     * (AgencyPortalTrait::grid(), Modules/AgencyApp/Http/Controllers/Admin/AgencyController.php)
     * - both slugs, because the country/region portal grids and the main
     * admin grid carry different permission_name values for the same action.
     * HasPermissions::can() already passes administrators and '*' holders, so
     * this is additional for everyone else, not a second bypass.
     */
    public function authorize($user, $model): bool
    {
        if (!$user || !$model) {
            return false;
        }

        if ($this->actorIsUnrestricted($user)) {
            return true;
        }

        return $this->agencyInScope($user, $model) && $this->hasSwitchPermission($user);
    }

    private function hasSwitchPermission($user): bool
    {
        return $user->can('change-users-agency-switch-agency') || $user->can('change-users-agency-switch-agencies');
    }

    /**
     * @throws ValidationException
     */
    public function handle(Model $model, Request $request)
    {
        $oldAgencyId = $request->old_agency_id;
        $newAgencyId = $request->new_agency_id;

        // Destination scope enforcement: authorize() only sees the source row, so
        // re-check both endpoints here for non-super admins before moving members.
        // The permission check is repeated too (MEDIUM-1, review): authorize()
        // is the only other place it runs, and this is the one choke point
        // ahead of every write below.
        $user = AdminFacade::user();
        if ($user && !$this->actorIsUnrestricted($user)) {
            $oldAgency = Agency::find($oldAgencyId);
            $newAgency = Agency::find($newAgencyId);
            if (!$this->agencyInScope($user, $oldAgency) || !$this->agencyInScope($user, $newAgency)) {
                throw new \Exception(__('admin.deny'));
            }
            if (!$this->hasSwitchPermission($user)) {
                throw new \Exception(__('admin.deny'));
            }
        }

        // the members (the owner is not one) move in one way only: the deletion of an agency moves them the same way (AgencyMembersMove)
        $moved = \Illuminate\Support\Facades\DB::transaction(fn () => \Modules\AgencyApp\Services\Agencies\AgencyMembersMove::moveAll((int) $oldAgencyId, (int) $newAgencyId));

        if ($moved === 0) {
            $error = new MessageBag([
                'title' => __('error_title_div'),
                'message' => __('cant it owner or no members to move'),
            ]);
            session()->flash('error', $error);
            throw new \Exception(__('cant it owner or no members to move'));
        }

        return $this->response()->success('success')->refresh();
    }

    public function form()
    {
        $this->hidden('old_agency_id', __('id'))->value($this->id);
        $currentId = $this->id;
        $this->select('new_agency_id', __('agency id'))->options(function ($value) use ($currentId) {
            $user = AdminFacade::user();
            if (!$user) {
                return [];
            }

            $unrestricted = $this->actorIsUnrestricted($user);
            // #359: the option list is cached, and that cache key must vary
            // with the actor's scope - a shared key would let the first
            // (possibly unrestricted) admin's unscoped result leak to every
            // later, more-restricted actor who opens the same modal.
            $cacheKey = $unrestricted ? 'agencies_select_options' : 'agencies_select_options_u' . $user->id;

            $agencies = Cache::remember($cacheKey, 300, function () use ($user, $unrestricted) {
                $query = Agency::query()
                    ->where(function ($query) {
                        $query->whereDoesntHave('additionalInfo')
                            ->orWhereHas('additionalInfo', fn($q) => $q->where('status', 1));
                    });

                if (!$unrestricted) {
                    $query = $this->scopeAgenciesToActor($query, $user);
                }

                return $query->select('id', 'name')
                    ->get()
                    ->pluck('name', 'id')
                    ->mapWithKeys(fn($name, $id) => [$id => $id . '_' . $name])
                    ->toArray();
            });
            unset($agencies[$currentId]);
            return $agencies;
        });
    }

    public function html()
    {
        return '<a href="javascript:void(0);" onclick="pu(' . $this->id . ')" ></a>
            <script>
            $.fn.modal.Constructor.prototype.enforceFocus = function () {};
            function pu(val) {

              $("#vid").val(val)
            }
            </script>
            ';
    }
}
