<?php

declare(strict_types=1);

namespace App\Admin\Support;

use Closure;

/**
 * The panel's system roles. The base seeds ONE role (administrator) and knows no other by name: every other system role (a portal's
 * container, e.g. 'portal_x') is registered by the feature that owns the portal,
 * from its provider's boot():
 *
 *   PortalRoles::register('portal_x', 'portal_x', [
 *       'seeder'     => PortalXRoleSeeder::class,
 *       'expected'   => fn () => ['exact', array_keys(PortalXRoleSeeder::PERMISSIONS)],
 *   ]);
 *
 * A registered role is locked: it cannot be edited, deleted, nor its name taken by a staff role (deleting one revokes real users' rewards
 * and cuts a whole portal's permissions). Spec keys, all optional:
 *  - holds_role bool, default true: an admin_users row whose `type` is this slug holds this role (PortalRoleHolders keeps that true);
 *  - hidden     bool, default false: kept out of the roles grid and the role pickers;
 *  - deny_admin bool, default false: an admin_users row holding this role is refused on the platform panel's routes (it works from its own portal);
 *  - seeder     a Seeder class PortalRolesSeeder runs to create the role and its permissions;
 *  - expected   Closure(): array{0:'exact'|'contains',1:list<string>}: what PortalRolesSeeder verifies the seeded role holds.
 * A slug is registered once: another owner taking it is a LogicException at boot; the same owner again (a provider booting twice in one
 * process) replaces quietly.
 */
final class PortalRoles
{
    /** @var array<string,array{owner:string,holds_role:bool,hidden:bool,deny_admin:bool,seeder:?string,expected:?Closure}> */
    private static array $roles = [];

    /** @param array{holds_role?:bool,hidden?:bool,deny_admin?:bool,seeder?:?string,expected?:?Closure} $spec */
    public static function register(string $owner, string $slug, array $spec = []): void
    {
        if (! preg_match('/^[a-z][a-z0-9_-]*$/D', $slug)) {
            throw new \InvalidArgumentException("not a panel role slug: {$slug}");
        }
        if (isset(self::$roles[$slug]) && self::$roles[$slug]['owner'] !== $owner) {
            throw new \LogicException("panel role '{$slug}' is already registered by '" . self::$roles[$slug]['owner'] . "' (second registration by '{$owner}')");
        }
        self::$roles[$slug] = [
            'owner' => $owner,
            'holds_role' => (bool) ($spec['holds_role'] ?? true),
            'hidden' => (bool) ($spec['hidden'] ?? false),
            'deny_admin' => (bool) ($spec['deny_admin'] ?? false),
            'seeder' => $spec['seeder'] ?? null,
            'expected' => $spec['expected'] ?? null,
        ];
    }

    /** @return list<string> every locked system role slug */
    public static function slugs(): array
    {
        return array_keys(self::$roles);
    }

    public static function isSystem(?string $slug): bool
    {
        return $slug !== null && isset(self::$roles[$slug]);
    }

    /** @return list<string> the locked roles the grid shows (a "System Role" badge instead of edit/delete) */
    public static function visibleSlugs(): array
    {
        return array_keys(array_filter(self::$roles, fn ($r) => ! $r['hidden']));
    }

    /** @return list<string> the locked roles kept out of the grid and the pickers */
    public static function hiddenSlugs(): array
    {
        return array_keys(array_filter(self::$roles, fn ($r) => $r['hidden']));
    }

    /** @return list<string> the locked roles the platform panel's routes refuse */
    public static function denyAdminSlugs(): array
    {
        return array_keys(array_filter(self::$roles, fn ($r) => $r['deny_admin']));
    }

    /** @return list<string> the admin_users types that hold the role of the same slug */
    public static function holderTypes(): array
    {
        return array_keys(array_filter(self::$roles, fn ($r) => $r['holds_role']));
    }

    /** @return list<class-string> */
    public static function seeders(): array
    {
        return array_values(array_filter(array_column(self::$roles, 'seeder')));
    }

    /** @return array<string,array{0:string,1:list<string>}> role slug => [mode, permission slugs] for every registered role that declares it */
    public static function expected(): array
    {
        $out = [];
        foreach (self::$roles as $slug => $role) {
            if ($role['expected'] !== null) {
                $out[$slug] = ($role['expected'])();
            }
        }

        return $out;
    }

    /** for tests: the registry starts empty again */
    public static function flush(): void
    {
        self::$roles = [];
    }
}
