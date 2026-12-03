<?php

namespace Database\Seeders;

use App\Admin\Support\PortalRoles;
use App\Services\Admin\PortalRoleHolders;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Single automated entry point for the permission surface of the system roles the features own.
 *
 * Registered in DatabaseSeeder (fresh install) and in the deploy (every -Seed deploy), so a seeder is never run by hand.
 *
 * ORDER IS LOAD-BEARING — this must run AFTER PermissionTypeSeeder:
 *   - the portals' own role seeders sync their roles straight from permission_types,
 *     which PermissionTypeSeeder truncates and rebuilds. Running before it
 *     would sync against a half-built pivot.
 *   - PermissionTypeSeeder ends by deleting every admin_permissions row it did
 *     not declare, so anything created here must be (re)created after it.
 * A side effect of that order: a grant PermissionTypeSeeder makes to a portal role is
 * then replaced by that role seeder's sync, so each role ends up with exactly the set
 * of its permission type. That is the intended outcome, not a regression.
 *
 * Nothing here touches a role outside the registered portal roles; ordinary staff roles (pm,
 * ...) are never read from or written to.
 */
class PortalRolesSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            // every system role is its feature's: the seeders they registered (PortalRoles), in registration order
            ...PortalRoles::seeders(),
        ]);

        // DatabaseSeeder creates the default portal accounts
        // before this seeder, and on a fresh install
        // the portal role does not exist yet then, so the default account's created hook
        // had nothing to attach. Now it does.
        PortalRoleHolders::ensureAll();

        \App\Models\Admin::flushAllCachedPermissions();

        $this->assertPortalRoleIntegrity();

        if (PortalRoles::seeders() !== []) {
            $this->command?->info('Portal roles verified.');
        }
    }

    /**
     * Fails loudly instead of letting a portal role drift to an empty or
     * stale permission set the way a menu gap did: nothing used to
     * compare the seeded roles against what the seeders actually declare, so a
     * role that ended up with zero (or with the old ad-hoc pile of ~100
     * unrelated grants) looked exactly like a healthy one.
     */
    private function assertPortalRoleIntegrity(): void
    {
        $expected = $this->expectedPermissionSlugs();

        $uncovered = array_diff($this->holderSlugs(), array_keys($expected));
        if ($uncovered !== []) {
            throw new \RuntimeException(
                'PortalRolesSeeder integrity check failed: portal role(s) '
                . implode(', ', $uncovered) . ' have no seeder declaring their permissions. '
                . 'Add them here, or they ship with whatever the database happens to hold.'
            );
        }

        $problems = [];

        foreach ($expected as $roleSlug => [$mode, $expectedSlugs]) {
            $roleId = DB::table('admin_roles')->where('slug', $roleSlug)->value('id');

            if (!$roleId) {
                $problems[] = "{$roleSlug}: role row is missing entirely";
                continue;
            }

            if ($expectedSlugs === []) {
                $problems[] = "{$roleSlug}: expected permission set resolved to empty";
                continue;
            }

            $actualSlugs = DB::table('admin_role_permissions as rp')
                ->join('admin_permissions as p', 'p.id', '=', 'rp.permission_id')
                ->where('rp.role_id', $roleId)
                ->pluck('p.slug')
                ->all();

            $missing = array_values(array_diff($expectedSlugs, $actualSlugs));
            if ($missing !== []) {
                $problems[] = "{$roleSlug}: missing " . count($missing) . ' permission(s) — ' . implode(', ', $missing);
            }

            // 'contains' roles (a feature's) are seeded additively, so extra grants
            // made from the panel are legitimate and must not break a deploy.
            if ($mode === 'exact') {
                $unexpected = array_values(array_diff($actualSlugs, $expectedSlugs));
                if ($unexpected !== []) {
                    $problems[] = "{$roleSlug}: carries " . count($unexpected)
                        . ' permission(s) the seeder never granted — ' . implode(', ', $unexpected);
                }
            }
        }

        if ($problems !== []) {
            throw new \RuntimeException(
                "PortalRolesSeeder integrity check failed:\n  - " . implode("\n  - ", $problems)
            );
        }
    }

    /**
     * The declared truth per portal role, as [comparison mode, slugs], from what each owning feature registered.
     * 'exact' mirrors a seeder that sync()s; 'contains' mirrors one that only grants.
     *
     * @return array<string, array{0: string, 1: string[]}>
     */
    private function expectedPermissionSlugs(): array
    {
        return PortalRoles::expected();
    }

    /** @return list<string> */
    private function holderSlugs(): array
    {
        return PortalRoles::holderTypes();
    }
}
