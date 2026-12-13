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

/** what a save of the agency form does: the saving and saved rules, the freeze history, the inline edit (the agencies split, card 9: moved verbatim out of AgencyController) */
trait AgencySaveRules
{
    protected function addSavingLogic(Form $form)
    {

        $form->saving(function (Form $form) {
            // The grid's "frozen" switch posts is_frozen alone. Everything
            // below is for the full edit form: a missing bd_id read as cleared
            // moved the agency to the default BD, and the owner bookkeeping
            // re-attached an owner who had left.
            if ($this->isInlineEdit()) {
                $this->recordFreezeHistoryIfChanged($form);

                return;
            }

            $originalOwnerId = $form->model()->getOriginal('app_owner_id');
            $isEditing = $form->isEditing();
            // Absent is not cleared: the browser always posts app_owner_id
            // (laravel-admin's select renders a hidden input of that name), so
            // a request without it keeps the owner. A posted empty selection
            // persists as NULL, never '' (1366s under strict SQL mode) or 0
            // (collides with every other ownerless agency under
            // uq_agencies_app_owner_id_type). Ownerless is valid (owner
            // 2026-09-01). Written as the validated integer, never the raw text.
            $ownerPosted = request()->has('app_owner_id');

            if ($ownerPosted) {
                $appOwnerId = (int) $form->input('app_owner_id') ?: null;
                $form->app_owner_id = $appOwnerId;
            } else {
                $appOwnerId = $originalOwnerId;
            }

            $currentAgencyId = $form->model()->id ?? null;

            if ($appOwnerId) {
                $existingAgency = Agency::where('app_owner_id', $appOwnerId)
                    ->when($currentAgencyId, function ($query) use ($currentAgencyId) {
                        $query->where('id', '!=', $currentAgencyId);
                    })
                    ->first();

                if ($existingAgency) {
                    $error = new \Illuminate\Support\MessageBag([
                        'app_owner_id' => [__('This user is already an owner of agency: ') . $existingAgency->name],
                    ]);
                    return back()->withInput()->withErrors($error);
                }

                // a host in another agency does not own this one (owner 11-14): refused, his membership is not moved
                try {
                    \Modules\AgencyApp\Support\Roles\HostAgencyRules::assertMayOwnHostAgency((int) $appOwnerId, $currentAgencyId === null ? null : (int) $currentAgencyId);
                } catch (\Modules\AgencyApp\Support\Roles\AgencyMembershipRefused $refused) {
                    return back()->withInput()->withErrors(new \Illuminate\Support\MessageBag(['app_owner_id' => [$refused->getMessage()]]));
                }
            }

            // no agency without a BD, and no default BD to fall back to (owner 11-24): a BD is made first. Without the BD add-on there is
            // no BD to give (and no box asked for one): the agency is saved with none
            if (\Modules\AgencyApp\Support\AgencyNeedsABd::missing($form)) {
                return back()->withInput()->withErrors(new \Illuminate\Support\MessageBag(['bd_id' => [__('agencyapp::dashboard.an_agency_needs_a_bd')]]));
            }
            $bd = app(\Modules\AgencyApp\Support\AgencyBdAnswers::class)->find($form->bd_id);
            if ($bd) {
                if ($bd->country_id == 0 || empty($bd->country_id)) {
                    $owner = User::select(['id', 'country_id'])->find($appOwnerId);
                    $form->country_id = $owner?->country_id ?: null;
                } else {
                    $form->country_id = $bd->country_id;
                }
            }

            $newOwnerId = $appOwnerId;
            $form->model()->type = 1;

            if ($form->model()->exists && $ownerPosted && $newOwnerId != $originalOwnerId) {

                $oldOwner = User::find($originalOwnerId);
                $agencyId = $form->model()->id;

                if ($oldOwner) {
                    // Owner directive 2026-09-01: losing app_owner_id ends
                    // OWNERSHIP, never MEMBERSHIP. Do NOT call
                    // UserHandling::kickUserFromAgency() here -- it fully
                    // detaches the user (resets agency_id/is_host/type_user,
                    // closes salary/log records, drops the 'host' milestone),
                    // which is correct for someone actually LEAVING the
                    // agency, not for an owner who stays a host of the same
                    // one. The former owner keeps agency_id/is_host and stays
                    // listed on the Hosts page until they leave on their own
                    // or an admin kicks them from there.
                    //
                    // What legitimately still closes here is ownership-only
                    // bookkeeping, not membership: the owner's own type=1
                    // UsersJoinedAgency row and the owner-specific milestone.
                    $ownerSince = UsersJoinedAgency::where('user_id', $oldOwner->id)
                        ->where('agency_id', $agencyId)
                        ->where('type', 1)
                        ->whereNull('leave_date')
                        ->min('join_date');
                    UsersJoinedAgency::where('user_id', $oldOwner->id)
                        ->where('agency_id', $agencyId)
                        ->where('type', 1)
                        ->whereNull('leave_date')
                        ->update([
                            'leave_date' => now(),
                            'status' => 'owner changed by admin',
                            'kicked_by_admin' => Auth::id(),
                        ]);

                    // ...and he stays a host of the agency (Salim 11-17): his membership is a stay of its own, opened now, so his users row
                    // (agency_id, is_host) and his stays say the same thing - not a closed stay beside an agency_id that still names it.
                    // It carries the owner stay's join_date (Mariam 11-17): the host centre, the targets list and the close ledger read a
                    // host's time in the agency from his latest stay, and a stay that began at the change showed his month's work as 0.
                    $stillIn = UsersJoinedAgency::where('user_id', $oldOwner->id)
                        ->where('agency_id', $agencyId)
                        ->whereNull('leave_date')
                        ->exists();
                    if (! $stillIn) {
                        UsersJoinedAgency::create([
                            'user_id' => $oldOwner->id,
                            'agency_id' => $agencyId,
                            'type' => UsersJoinedAgency::JOINED_AS_MEMBER,
                            'join_date' => $ownerSince ?? now(),
                            'status' => 'Joined',
                        ]);
                    }

                    \App\Support\FeatureCalls::call('milestones.revoke', null, $oldOwner, 'host-agency-owner');
                }

                // Grant the milestone to the incoming owner, mirroring the
                // observer branch this controller now supersedes. Idempotent:
                // grantMilestoneToUser no-ops if the reward already exists.
                if ($newOwnerId) {
                    \App\Support\FeatureCalls::call('milestones.grant', null, intval($newOwnerId), 'host-agency-owner');
                }
            }

            // The incoming owner in a different agency was moved out of it here (detached, then pointed at this one). Owner 11-14: a host
            // in another agency does not own this one, and nobody is moved for it: it is refused above.

            User::where('id', intval($appOwnerId))->update([
                'is_host' => 1,
                'agency_id' => $form->model()->id,
            ]);

            $bd = app(\Modules\AgencyApp\Support\AgencyBdAnswers::class)->find($form->bd_id);
            if ($bd) {
                if ($bd->country_id == 0 || empty($bd->country_id)) {
                    $owner = User::select(['id', 'country_id'])->find($form->input('app_owner_id') ?? $form->model()->app_owner_id);
                    $form->model()->country_id = $owner?->country_id ?: null;
                } else {
                    $form->model()->country_id = $bd->country_id;
                }
            }
        });
    }

    protected function addSavedLogic(Form $form)
    {
        $form->saved(function (Form $form) {

            // Owner directive 2026-09-01: this only ever ADDS the new owner as
            // a member — there is intentionally no code here that removes the
            // outgoing owner's membership. Losing app_owner_id ends someone's
            // OWNERSHIP, not their presence in the agency: the former owner
            // keeps agency_id / is_host and stays listed on the Hosts page
            // until they leave on their own or an admin kicks them from there.
            // Do not "fix" this by adding a detach for the old owner.
            $appOwnerId = intval($form->model()->app_owner_id);

            // An ownerless agency has app_owner_id = NULL -> intval() = 0.
            // Without this guard the block below would update user id 0 (a
            // harmless no-op) but then CREATE a phantom UsersJoinedAgency row
            // claiming "user 0 owns this agency" — there is nothing to do
            // here when there is no owner.
            if ($appOwnerId && !$this->isInlineEdit()) {
                User::where('id', $appOwnerId)->update([
                    'is_host' => 1,
                    'agency_id' => $form->model()->id,
                ]);
                \Modules\AgencyApp\Support\Roles\UserRoles::sync([$appOwnerId]);

                $exists = UsersJoinedAgency::where([
                    'user_id' => $appOwnerId,
                    'agency_id' => $form->model()->id,
                    'type' => 1,
                ])->whereNull('leave_date')->exists();

                if (!$exists) {
                    UsersJoinedAgency::create([
                        'user_id' => $appOwnerId,
                        'agency_id' => $form->model()->id,
                        'type' => 1,
                        'join_date' => now(),
                        'status' => 'Joined',
                    ]);
                }
            }

            Cache::forget('agency_' . $form->model()->id . '_v2');
        });
    }

    /** laravel-admin's grid inline edits (Form::isEditable()). */
    private function isInlineEdit(): bool
    {
        return request()->has('_edit_inline') || request()->has('_editable');
    }

    /**
     * voice-room/meow-live-backend#44: one row per ACTUAL is_frozen change -
     * not every inline-edit save, only the ones that really flip the value.
     * Read BEFORE $form saves (getOriginal(), the model as loaded, never the
     * posted value) so a no-op save (posting the same value already stored)
     * writes nothing.
     */
    private function recordFreezeHistoryIfChanged(Form $form): void
    {
        if (!$this->inlineEditTouchesOnlyGridColumns()) {
            return;
        }

        $agency = $form->model();
        $before = (bool) $agency->getOriginal('is_frozen');
        $after = (bool) request('is_frozen');

        if ($before === $after) {
            return;
        }

        AgencyFreezeHistory::create([
            'agency_id' => $agency->id,
            'admin_id' => Admin::user()?->id,
            'frozen' => $after,
            'created_at' => now(),
        ]);
    }

    private function inlineEditTouchesOnlyGridColumns(): bool
    {
        $meta = ['_token', '_method', '_edit_inline', '_editable', '_pjax'];

        if (request()->has('_editable')) {
            if (!is_string(request('name'))) {
                return false;
            }

            $columns = array_merge(
                [request('name')],
                array_keys(request()->except(array_merge($meta, ['pk', 'name', 'value'])))
            );
            $value = request('value');
        } else {
            $columns = array_keys(request()->except($meta));
            $value = request('is_frozen');
        }

        return $columns === self::INLINE_EDITABLE_COLUMNS
            && is_scalar($value)
            && in_array((string) $value, ['0', '1'], true);
    }
}
