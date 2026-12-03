<?php

namespace App\Services\Admin;

use App\Models\Admin;
use Illuminate\Support\Facades\DB;

/**
 * The one rule: an admin_users row whose type is a registered portal role type
 * (PortalRoles, holds_role) holds the admin_roles row whose slug is that same type.
 *
 * The role is the only thing that grants such an account its permissions. Yet a creation path
 * could insert the account and never attach it: rows with zero admin_role_users rows, whose
 * writes silently failed because can() had nothing to answer from.
 *
 * Sub-account types are absent on purpose: their parent picks their role from its own portal.
 * Employee roles are chosen on the admin form. Neither is ever touched here, and no role is
 * ever removed from anyone.
 *
 * Called from the created hook of the models that are such accounts (HoldsPortalRole), from
 * the raw inserts that bypass those models, from every portal login gate, and
 * from PortalRolesSeeder. The migration 2026_09_27_200000 applies the same
 * rule to rows that already exist.
 */
class PortalRoleHolders
{
    /** the admin_users types that hold the role of the same slug: what the features owning a portal registered (PortalRoles) */
    public static function types(): array
    {
        return \App\Admin\Support\PortalRoles::holderTypes();
    }

    /**
     * Attach the account's portal role if it is missing. Returns true when a
     * row was written. Idempotent; a missing role row (a fresh install before
     * PortalRolesSeeder has run) is a no-op that the seeder heals later.
     *
     * Called from signInPanelStaff() before the row is known to be soft-deleted
     * elsewhere -- findPanelStaffByType() does not filter deleted_at either --
     * so a trashed row is skipped here rather than granted a role on its way
     * out the door.
     */
    public static function ensureFor(int $adminUserId): bool
    {
        $attached = DB::transaction(function () use ($adminUserId) {
            // The row lock serialises two logins of one account, which would
            // otherwise both see "missing" and insert twice: admin_role_users
            // has no unique index to refuse the second.
            $account = DB::table('admin_users')->where('id', $adminUserId)->lockForUpdate()->first(['type', 'deleted_at']);

            if (! $account || $account->deleted_at !== null || ! in_array($account->type, self::types(), true)) {
                return false;
            }

            $type = $account->type;

            $roleId = DB::table('admin_roles')->where('slug', $type)->value('id');

            if (! $roleId) {
                return false;
            }

            $held = DB::table('admin_role_users')
                ->where('user_id', $adminUserId)
                ->where('role_id', $roleId)
                ->exists();

            if ($held) {
                return false;
            }

            DB::table('admin_role_users')->insert([
                'role_id'    => $roleId,
                'user_id'    => $adminUserId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return true;
        });

        if ($attached) {
            // The slug set is cached per account for an hour; without this an
            // already signed-in portal account would keep answering from the empty set.
            Admin::forgetCachedPermissionsFor($adminUserId);
        }

        return $attached;
    }

    /**
     * Apply the rule to every existing account. Returns the number of role
     * rows written. One set-based insert per type; the role id is read first
     * rather than joined on slug = type, so no cross-table string comparison
     * can trip over a collation that differs between two tables on one install.
     */
    public static function ensureAll(): int
    {
        $written = 0;

        foreach (self::types() as $type) {
            $roleId = DB::table('admin_roles')->where('slug', $type)->value('id');

            if (! $roleId) {
                continue;
            }

            $now = now();

            $written += (int) DB::table('admin_role_users')->insertUsing(
                ['role_id', 'user_id', 'created_at', 'updated_at'],
                DB::table('admin_users as u')
                    ->selectRaw('?, u.id, ?, ?', [$roleId, $now, $now])
                    ->where('u.type', $type)
                    ->whereNull('u.deleted_at')
                    ->whereNotExists(function ($q) use ($roleId) {
                        $q->selectRaw('1')
                            ->from('admin_role_users as ru')
                            ->whereColumn('ru.user_id', 'u.id')
                            ->where('ru.role_id', $roleId);
                    })
            );
        }

        if ($written > 0) {
            Admin::flushAllCachedPermissions();
        }

        return $written;
    }
}
