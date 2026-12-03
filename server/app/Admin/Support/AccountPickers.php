<?php

namespace App\Admin\Support;

use App\Contracts\AdminRecordScope;
use Closure;
use Encore\Admin\Facades\Admin;

/**
 * What the panel's user pickers (the dropdowns that choose a user for a link or a role) share: the areas the signed-in admin may
 * see, fail-closed, and the filter for "this user does not hold that role". The pickers themselves live with the feature whose link they fill.
 */
final class AccountPickers
{
    /** An area id no row carries (the column is 0 or a real id): the "nobody" list for whereIn(). */
    private const NO_AREA = [-1];

    /**
     * Area ids in scope for the authenticated admin, derived server-side and fail-closed. Covers every admin role that reaches the
     * search dropdowns:
     *   - No admin session                -> [-1] (zero rows)
     *   - Unrestricted admin (super/*)    -> [] (no restriction)
     *   - Account scoped to areas         -> AdminRecordScope::scopedIds()
     *   - Any other account               -> AdminRecordScope::ownAreaIds() (its own area)
     * A client-supplied area id is only ever INTERSECTED with this scope, never used to replace it: an out-of-scope value yields
     * [-1] (zero rows). Return shape suits the `->when($ids, fn($q) => $q->whereIn(<the area column>, $ids))` idiom, where [] means "all".
     */
    public static function scopedAreaIds($requestedAreaId = null): array
    {
        $admin = Admin::user();

        if (!$admin) {
            return self::NO_AREA;
        }

        if ($admin->isAdministrator() || $admin->can('*')) {
            $scope = [];
        } else {
            // The shared scope answers [0] for "reaches nothing", but the area column defaults to 0, so a
            // whereIn(<area column>, [0]) in the search repositories would list every area-0 user.
            $scope = \App\Support\Scope\PortalScope::current()->areaIds();
            if ($scope === []) {
                // [] is "unrestricted" for the platform; an account that is not super (*) must never inherit it. An
                // employee / feature-portal admin / typeless / sub_super account is confined to its own area, or to nothing.
                $scope = app(AdminRecordScope::class)->ownAreaIds($admin) ?: self::NO_AREA;
            } elseif ($scope === [0]) {
                $scope = self::NO_AREA;
            }
        }

        $requested = empty($requestedAreaId) ? [] : array_map('intval', (array) $requestedAreaId);

        if (empty($requested)) {
            return $scope;
        }

        if (empty($scope)) {
            return $requested;
        }

        $allowed = array_values(array_intersect($scope, $requested));

        return empty($allowed) ? self::NO_AREA : $allowed;
    }

    /**
     * The areas a picker is limited to for an area-bound account (AdminRecordScope::areaBoundKinds(): it sees users of its OWN areas only); anyone else - the
     * platform, a non-scoped account - keeps the picker it had ([] = no limit). Fail-closed for a scoped account: scopedAreaIds() never returns [] for one.
     */
    public static function tenantAreaIds(): array
    {
        return in_array(\App\Support\Scope\PortalScope::current()->kind(), app(AdminRecordScope::class)->areaBoundKinds(), true)
            ? self::scopedAreaIds()
            : [];
    }

    /**
     * The areas of the account named by the request when it is one of AdminRecordScope::areaManagerKinds() (an account that manages
     * areas, or its sub account), or null when it is not (unknown, deleted, another kind of account). The request names the account; WHAT the signed-in admin may see of it is still cut by the callers' area ids.
     */
    public static function areaManagerAreaIds($accountId): ?array
    {
        $scope = app(AdminRecordScope::class);
        $account = $scope->lookupAccount((int) $accountId);

        if (! in_array($account['kind'], $scope->areaManagerKinds(), true)) {
            return null;
        }

        return array_values(array_filter(array_map('intval', $account['area_ids']), fn (int $id) => $id > 0));
    }

    /**
     * "This account does not hold that role": the role flags (the is_* flags) are
     * columns the features add to users. A base without them has no such account, so the filter has nothing to exclude.
     */
    public static function unflagged(string $column): Closure
    {
        return function ($query) use ($column) {
            if (\App\Support\SchemaProbe::hasColumn('users', $column)) {
                $query->where($column, 0)->orWhereNull($column);
            }
        };
    }
}
