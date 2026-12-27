<?php

namespace Modules\AgencyApp\Observers;

use Modules\AgencyApp\Entities\Agency;
use Modules\AgencyApp\Entities\AgencyJoinRequest;
use App\Models\User;
use Modules\AgencyApp\Entities\UsersJoinedAgency;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Services\Agencies\HostTermCloser;

class AgencyObserver
{
    /**
     * When true, the ownership-transfer branch of updated() is skipped because
     * the caller (Admin\AgencyController) already performs its own ownership
     * bookkeeping (closing the owner's UsersJoinedAgency row, milestone swap)
     * inside its own locked transaction. Still needed after the 2026-09-01
     * owner directive even though neither side touches membership anymore:
     * without this flag, updatePreviousAgencyJoined() below would find the
     * owner's join row already closed by the controller and fabricate a
     * phantom type=2 "joined and instantly left" history row for someone who
     * never actually left. Scoped per-request/action and always reset in a
     * finally block by the caller.
     */
    public static bool $skipOwnershipTransfer = false;

    /**
     * A host in an agency does not own another one (owner 11-14): whatever path writes a host agency for him (the app's request, the admin's
     * form, another feature), it is refused and his membership is not moved. The doors say it first in their own words; this is the backstop.
     */
    public function creating(Agency $agency): void
    {
        if ((int) ($agency->type ?? 1) === 1 && (int) $agency->app_owner_id > 0) {
            \Modules\AgencyApp\Support\Roles\HostAgencyRules::assertMayOwnHostAgency((int) $agency->app_owner_id, null);
        }
    }

    /** the same when a host agency gets another owner */
    public function updating(Agency $agency): void
    {
        if ($agency->isDirty('app_owner_id') && (int) ($agency->type ?? 1) === 1 && (int) $agency->app_owner_id > 0) {
            \Modules\AgencyApp\Support\Roles\HostAgencyRules::assertMayOwnHostAgency((int) $agency->app_owner_id, (int) $agency->getKey());
        }
    }

    /** an agency written, or given another owner: the label of its owners (the one before and the one now) follows their roles */
    public function saved(Agency $agency): void
    {
        if ($agency->wasRecentlyCreated || $agency->wasChanged('app_owner_id')) {
            \Modules\AgencyApp\Support\Roles\UserRoles::sync([(int) $agency->getOriginal('app_owner_id'), (int) $agency->app_owner_id]);
        }
    }

    /**
     * Handle the Agency "created" event.
     *
     * @return void
     */
    public function created(Agency $agency)
    {
        $this->backfillCountryFromOwner($agency);

        $user = User::find($agency->app_owner_id);

        // An agency with no owner is a normal state since the 2026-09-01
        // directive (the seat stays vacant until someone is assigned), and
        // everything below is owner bookkeeping. Only the changeUserAgency call
        // was guarded: grantMilestoneToUser is typed User|int, so a null owner
        // raised a TypeError before the join-row write could dereference it.
        // Not reachable from the admin form, which requires an owner on create,
        // but reachable from any other Agency::create() -- a seeder, a fixture,
        // or the next panel that mirrors the edit form's optional owner.
        if (! $user) {
            return;
        }

        // Centralized method: also closes any prior agency's salary record
        // and never resets the diamond counter.
        app(\Modules\AgencyApp\Support\Agencies\AgencyMembership::class)->changeUserAgency($user, $agency->id, 2);

        \App\Support\FeatureCalls::call('milestones.grant', null, $user, 'host-agency-owner');
        $exists = UsersJoinedAgency::where([
            'user_id' =>  $user->id,
            'agency_id' => $agency->id,
            'type' => 1,
        ])->whereNull('leave_date')->exists();

        if (!$exists) {
            UsersJoinedAgency::create([
                'user_id' => $user->id,
                'agency_id' => $agency->id,
                'type' => 1,
                'join_date' => now(),
                'status' => 'Joined',
            ]);
        }

        info('create host-agency-owner milestone');
    }

    /**
     * Handle the Agency "updated" event.
     *
     * @return void
     */
    public function updated(Agency $agency)
    {
        if (!$agency->wasChanged('app_owner_id')) {
            return;
        }

        // Admin\AgencyController performs its own ownership bookkeeping
        // (new-owner assignment + join rows + milestone swap) inside its own
        // locked transaction, so skip this branch to avoid double-writing it
        // (see the property doc above for the phantom-row reason this still
        // matters post owner-directive). Other write paths (Bd, Domain,
        // SalaryTransaction, AgencyApp) do NOT set this flag and still rely on
        // this branch as their transfer source -- none of them reset the old
        // owner's membership anymore either, per the 2026-09-01 owner directive.
        if (self::$skipOwnershipTransfer) {
            return;
        }

        $originalOwnerId = $agency->getOriginal('app_owner_id');
        $newOwnerId = $agency->app_owner_id;

        if ($originalOwnerId) {
            $oldOwner = User::find($originalOwnerId);
            if ($oldOwner) {
                // Owner directive 2026-09-01: losing app_owner_id ends
                // OWNERSHIP, never MEMBERSHIP. The old-owner detach that used
                // to live here (UserHandling::changeUserAgency($oldOwner, 0, 0)
                // + is_host = 0) is deliberately removed: the former owner
                // keeps agency_id / is_host and stays listed on the Hosts page
                // until they leave on their own or an admin kicks them from
                // there. Do not restore a detach here. What legitimately stays
                // is ownership-only bookkeeping: the owner-specific milestone
                // and closing the ownership join record below.
                \App\Support\FeatureCalls::call('milestones.revoke', null, $oldOwner, 'host-agency-owner');
                HostTermCloser::closePreviousJoinByAdmin($oldOwner, $agency->id);
                info('remove host-agency-owner milestone from old owner');
            }
        }

        if ($newOwnerId) {
            $newUser = User::find($newOwnerId);
            if ($newUser) {
                app(\Modules\AgencyApp\Support\Agencies\AgencyMembership::class)->changeUserAgency($newUser, $agency->id, 2);
                $newUser->is_host = 1;
                $newUser->save();

                \App\Support\FeatureCalls::call('milestones.grant', null, $newUser, 'host-agency-owner');

                $exists = UsersJoinedAgency::where([
                    'user_id' =>  $newUser->id,
                    'agency_id' => $agency->id,
                    'type' => 1,
                ])->whereNull('leave_date')->exists();

                if (!$exists) {
                    UsersJoinedAgency::create([
                        'user_id' => $newUser->id,
                        'agency_id' => $agency->id,
                        'type' => 1,
                        'join_date' => now(),
                        'status' => 'Joined',
                    ]);
                }
                info('grant host-agency-owner milestone to new owner');
            }
        }

        User::query()->where('id', $agency->app_owner_id)->update(['agency_id' => $agency->id]);
    }

    /**
     * Handle the Agency "deleted" event.
     *
     * @return void
     */
    public function deleted(Agency $agency)
    {
        //            if ($agency->Host_agency) {
        AgencyJoinRequest::query()->where('agency_id', $agency->id)->delete();

        $owner = User::find($agency->app_owner_id);
        if ($owner) {
            // Use centralized method to remove owner from agency
            app(\Modules\AgencyApp\Support\Agencies\AgencyMembership::class)->changeUserAgency($owner, 0, 0);
        }

        app(\Modules\AgencyApp\Support\Agencies\AgencyMembership::class)->kickOfAllUsersFromAgency($agency);
        // anyone still pointing at it is in no agency now, and his label follows (users.type_user is written by UserRoles::sync alone)
        $left = User::query()->where('agency_id', $agency->id)->pluck('id')->all();
        if ($left !== []) {
            User::query()->whereIn('id', $left)->update(['agency_id' => 0, 'is_host' => 0]);
            \Modules\AgencyApp\Support\Roles\UserRoles::sync($left);
        }
        $joinedAgency = UsersJoinedAgency::where(['agency_id' => $agency->id])->get();
        if ($joinedAgency) UsersJoinedAgency::where('agency_id', $agency->id)->update(['leave_date' => now(), 'status' => 'delete agency from admin']);

        if ($owner) {
            \App\Support\FeatureCalls::call('milestones.revoke', null, $owner, 'host-agency-owner');
        }
        info('delete host-agency-owner milestone');
        //            }
    }

    /**
     * AgencyService::create() (the /api/create-agency path) has never written
     * country_id, so every app-submitted request lands NULL and stays invisible
     * to any country-scoped admin screen keyed on it -- e.g.
     * Modules\AgencyApp\Http\Controllers\web\RequestAgencyController::grid(),
     * whose whereIn('country_id', ...) simply never matches a NULL row. The
     * agency follows its owner's country: the same source
     * Modules\AgencyApp\Http\Controllers\Admin\AgencyController's own form already falls back to
     * ("if ($bd->country_id == 0 ...) $form->country_id = $owner?->country_id")
     * when the BD being assigned carries no country of its own.
     *
     * A raw DB write, not $agency->update(): Agency also carries
     * DefaultBdAssignmentTrait, whose creating()/updating() listener treats a
     * newly non-empty country_id as "this row is now eligible for the default
     * BD" and stamps bd_id. Until 2026-09-09 that listener did worse -- it
     * searched per country, could never match the seeded global default, and
     * threw NoDefaultBdException, so going through Eloquent here aborted
     * agency creation outright. The throw is gone; the raw write stays,
     * because the assignment itself is the thing this method must not do (see
     * the bd_id paragraph below).
     *
     * Deliberately does not also set $agency->country_id in memory:
     * AgencyService::create() calls $agency->update(['img' => ...]) right
     * after the agency is created (the letter-avatar fallback), and an
     * Eloquent update() re-fires DefaultBdAssignmentTrait's updating()
     * listener against whatever is on the model at that point -- setting the
     * attribute here reaches that listener one statement later with a country
     * and no BD, which is exactly the case it assigns on. The DB row is
     * correct; a caller that needs the in-memory value must refetch, as
     * AgencyService::create() already does (agencyRepository->findById()).
     *
     * bd_id is left untouched on purpose. Assigning a request to a specific BD
     * is a separate, existing human step (Modules\AgencyApp\Http\Controllers\Admin\AgencyController's
     * own accept/edit flow already derives country_id FROM the bd_id an admin
     * picks there) -- inventing an automatic assignee here, on top of that,
     * would be new policy this fix was not asked to make.
     */
    private function backfillCountryFromOwner(Agency $agency): void
    {
        if (!empty($agency->country_id) || empty($agency->app_owner_id)) {
            return;
        }

        $ownerCountryId = User::where('id', $agency->app_owner_id)->value('country_id');

        if (empty($ownerCountryId)) {
            return;
        }

        DB::table('agencies')->where('id', $agency->id)->update(['country_id' => $ownerCountryId]);
    }

}
