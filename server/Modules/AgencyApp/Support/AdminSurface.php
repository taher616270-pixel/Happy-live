<?php

namespace Modules\AgencyApp\Support;

use App\Models\Admin;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Entities\Agency;
use Modules\AgencyApp\Entities\AgencyManagerDeleted;
use App\Support\ModelExtensions;

/**
 * What a panel account (admin_users) is to the agencies: the agency it owns, the agencies it manages, and the audit row left when
 * it is deleted. The Admin model used to define these itself; a base without the feature has none of them.
 */
final class AdminSurface
{
    public static function register(): void
    {
        Admin::resolveRelationUsing('agency', fn ($admin) => $admin->hasOne(Agency::class, 'owner_id'));

        // The local key is app_id, not the default id. `agencies.agency_manger_id` holds a users.id everywhere it is written or
        // queried: the deleting hook below reads $admin->app_id, AdminUsersController filters on $adminUser->app_id, and
        // Agency::agencyManager() is a belongsTo(User::class). admin_users.id is a panel row number from a different id space
        // that happens to share the same numeric range. The BD grid eager-loads it as createdBy.agencies (and withCount).
        Admin::resolveRelationUsing('agencies', fn ($admin) => $admin->hasMany(Agency::class, 'agency_manger_id', 'app_id'));
        // admin.agency_id: the agency the panel account owns, part of the account's array/JSON form (it used to be an accessor on the model)
        ModelExtensions::attribute('admin', 'agency_id', function ($admin) {
            // If agency is already eager-loaded, use it directly (no extra query)
            if ($admin->relationLoaded('agency')) {
                return $admin->agency?->id;
            }

            return \Illuminate\Support\Facades\Cache::remember(
                "admin_agency_id_{$admin->id}",
                300,
                fn () => @$admin->agency?->id
            );
        }, true);

        // Owner decision 2026-09-18 (#100): agency_manger_id is the agency's OWNER and nobody else, so it is not reassigned when a
        // panel account is deleted (it used to hand every one of those agencies - their wallet, salaries and members' numbers - to
        // the `system_default_manger` user, a stranger to each of them). Ownership is permanent (2026-09-01) and survives the
        // deletion of the owner's panel row; the audit row records which agencies the deleted account was attached to.
        $audit = function ($admin) {
            $appId = $admin->app_id;

            // An admin with no linked app user manages nothing (#139): where(col, null) is IS NULL.
            if ($appId === null || $appId === '' || (int) $appId === 0) {
                return;
            }

            DB::transaction(function () use ($appId) {
                $agencyIds = Agency::where('agency_manger_id', $appId)
                    ->pluck('id')
                    ->implode(',');

                AgencyManagerDeleted::create([
                    'admin_id' => Auth::id(),
                    'agency_manger_id' => $appId,
                    'agencies_id' => $agencyIds,
                ]);
            });
        };
        Admin::deleting($audit);
    }
}
