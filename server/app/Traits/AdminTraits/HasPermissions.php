<?php

namespace App\Traits\AdminTraits;

use Illuminate\Support\Collection;

trait HasPermissions
{
    /**
     * Permission caches are versioned + TTL-bound. Any role/permission write
     * calls flushAllCachedPermissions(), which bumps the global version key and
     * atomically invalidates every admin's cached set (stale keys just expire).
     * The TTL is the safety net: a write path that skips the flush (raw SQL,
     * artisan tinker, a future seeder) self-heals within the hour instead of
     * persisting forever — a forever-cached empty set once locked the panel.
     */
    private const PERMISSION_CACHE_TTL = 3600;

    private const PERMISSION_CACHE_VERSION_KEY = 'admin_perm_cache_version';

    /**
     * Get all permissions of user.
     *
     * @return mixed
     */
    public function allPermissions(): Collection
    {
        return \Cache::remember($this->permissionCacheKey('user_permissions'), self::PERMISSION_CACHE_TTL, function () {
            return $this->roles()
                ->with('permissions:id,slug,http_method,http_path')
                ->get()
                ->pluck('permissions')
                ->flatten()
                ->merge($this->permissions()->get(array_map(
                    fn ($column) => $this->permissions()->getRelated()->qualifyColumn($column),
                    ['id', 'slug', 'http_method', 'http_path']
                )))
                ->unique('id')
                ->values();
        });
    }

    /**
     * The slug set can() answers from: role permissions UNION direct
     * (admin_user_permissions) permissions - the same two sources as
     * allPermissions() and as the vendor can() this overrides. It used to read
     * roles only, so a direct '*' made isPlatformAdmin() true while can('*')
     * stayed false.
     *
     * Direct rows are queried, not read off $this->permissions, so a flush after
     * a pivot write is not undone by a relation already loaded on the instance.
     */
    public function cachedPermissions()
    {
        return \Cache::remember($this->permissionCacheKey('admin_user_permissions'), self::PERMISSION_CACHE_TTL, function () {
            return $this->roles()->with('permissions:id,slug')->get()
                ->pluck('permissions')->flatten()->pluck('slug')
                ->merge($this->permissions()->pluck('slug'))
                ->unique()
                ->values();
        });
    }

    /**
     * Check if user has permission.
     *
     * @param $ability
     * @param array $arguments
     *
     * @return bool
     */
    public function can($ability, $arguments = []): bool
    {

        // Super admin check
        if ($this->isAdministrator()) {
            return true;
        }

        $permissions = $this->cachedPermissions();

        // Allow everything if wildcard
        if ($permissions->contains('*')) {
            return true;
        }

        // An empty ability is a caller that could not name what it wanted, and
        // it used to answer "yes, anything". Any screen reduced to
        // can($this->permission_name) with permission_name left unset was
        // therefore wide open, and read as guarded.
        //
        // Audited before closing: no caller reaches here with an
        // empty ability today. The one that computes its slug from a
        // controller -- EnforceResourcePermission::handle line 101-105 --
        // returns early when permission_name is blank (the known 9 controllers
        // / 22 write routes gap) and never calls can(''), and every other
        // caller passes a literal or a 'verb-' . $name concatenation, which
        // cannot be empty. So this closes a latent hazard at zero behavioural
        // cost rather than changing any current decision.
        if (empty($ability)) {
            return false;
        }

        return $permissions->contains($ability);
    }

    /**
     * Check if user has no permission.
     *
     * @param $permission
     *
     * @return bool
     */
    public function cannot(string $permission): bool
    {
        return !$this->can($permission);
    }

    /**
     * Check if user is administrator.
     *
     * @return mixed
     */
    public function isAdministrator(): bool
    {
        return $this->isRole('administrator') || $this->isRole('developer');
    }

    /**
     * Authoritative "platform admin / app owner" test for security guards.
     *
     * Unlike isAdministrator() (which only knows the 'administrator'/'developer'
     * slugs), this also covers the actually-seeded top role slug 'admin' and any
     * role carrying the '*' wildcard permission. Used by the RBAC guard to decide
     * who bypasses privilege-escalation / view-only / owner-protection rules.
     */
    public function isPlatformAdmin(): bool
    {
        if ($this->isRole('admin') || $this->isRole('administrator') || $this->isRole('developer')) {
            return true;
        }

        return $this->allPermissions()->pluck('slug')->contains('*');
    }

    /**
     * Check if user is $role.
     *
     * @param string $role
     *
     * @return mixed
     */
    public function isRole(string $role): bool
    {
        return $this->roles->pluck('slug')->contains($role);
    }

    /**
     * Check if user in $roles.
     *
     * @param array $roles
     *
     * @return mixed
     */
    public function inRoles(array $roles = []): bool
    {
        return $this->roles->pluck('slug')->intersect($roles)->isNotEmpty();
    }

    /**
     * If visible for roles.
     *
     * @param $roles
     *
     * @return bool
     */
    public function visible(array $roles = []): bool
    {
        if (empty($roles)) {
            return true;
        }

        $roles = array_column($roles, 'slug');

        return $this->inRoles($roles) || $this->isAdministrator();
    }

    /**
     * Clear cached permissions (after role/permission update).
     */
    public function forgetCachedPermissions(): void
    {
        static::forgetCachedPermissionsFor($this->id);
    }

    /**
     * Same as forgetCachedPermissions() but by id — for write points that touch
     * admin_role_users with raw DB queries and have no model instance at hand.
     */
    public static function forgetCachedPermissionsFor($adminId): void
    {
        $version = \Cache::get(self::PERMISSION_CACHE_VERSION_KEY, 1);

        \Cache::forget("admin_user_permissions_{$adminId}_v{$version}");
        \Cache::forget("user_permissions_{$adminId}_v{$version}");

        // Legacy unversioned keys (pre-versioning deploys) — drop them too so a
        // rollout mid-session can't serve a stale set.
        \Cache::forget("admin_user_permissions_{$adminId}");
        \Cache::forget("user_permissions_{$adminId}");
    }

    /**
     * Invalidate the cached permission sets of EVERY admin at once by bumping
     * the global version key (superseded keys expire via their TTL). Call this
     * from any write point that touches admin_permissions,
     * admin_role_permissions or admin_role_users — role forms, permission
     * forms, seeders. Those writes go through Eloquent sync() and raw DB
     * inserts, neither of which fires model events, so explicit calls at the
     * write points are the reliable invalidation — observers would miss them.
     */
    public static function flushAllCachedPermissions(): void
    {
        // After the commit: flushed inside the write's transaction, a request
        // reading between the flush and the commit re-caches the old set for
        // the full TTL. Outside a transaction this runs immediately.
        \DB::afterCommit(function () {
            \Cache::add(self::PERMISSION_CACHE_VERSION_KEY, 1);
            \Cache::increment(self::PERMISSION_CACHE_VERSION_KEY);

            // AdminRbacGuard::containsSuperRole() caches which roles hold `*` for
            // 600s; a role that just gained or lost it must count immediately.
            \Cache::forget('rbac_super_role_ids');
        });
    }

    private function permissionCacheKey(string $prefix): string
    {
        $version = \Cache::get(self::PERMISSION_CACHE_VERSION_KEY, 1);

        return "{$prefix}_{$this->id}_v{$version}";
    }

    /**
     * Detach models from the relationship.
     *
     * @return void
     */
    protected static function bootHasPermissions()
    {
        static::saved(function ($model) {
            $model->forgetCachedPermissions();
        });

        static::deleting(function ($model) {
            $model->roles()->detach();
            $model->permissions()->detach();
            $model->forgetCachedPermissions();
        });
    }
}
