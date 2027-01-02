<?php

namespace Database\Seeders;

use App\Models\RoleCategory;
use App\Enums\PermissionType;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;


class PermissionTypeSeeder extends Seeder
{
    /**
     * The only slugs this seeder deletes: the five gates of the retired `config` group (nothing checked them). The 35 dead gates of 2026-11-13 are NOT here on purpose:
     * they are taken by database/migrations/2026_11_13_130000_retire_the_dead_panel_gates.php, which keeps their grants first; a seeder that ran before that
     * migration would have deleted them without a backup. A feature that retires a gate says so itself
     * (FeatureRegistrations::retiredPermissions) and this seeder deletes that row with its grants.
     *
     * The prune never deletes a row the tree below does not declare: a gate a migration created and the tree did not
     * mirror keeps its row and every role's grant. A dead row lingering is acceptable; a live gate vanishing is not.
     */
    public const RETIRED_SLUGS = ['browse-config', 'create-config', 'edit-config', 'delete-config', 'show-config'];

    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        // the permission types a live role holds (country, region...) belong to the feature that owns that account type, and that feature may not be registered
        // right now (not installed yet, its install refused, or only another feature declares a type of its own): this rebuild cannot know them and must not
        // take them away. Every non-admin row stays; what a declaration adds is planted on top.
        $liveTypes = $this->liveNonAdminTypes();
        $grantedTypes = $this->grantedTypesOfLivePermissions();
        DB::table('permission_types')->truncate();
        DB::table('role_categories')->truncate();

        $categories = $this->baseCategories();




        // A gate a FEATURE declares itself (feature.json slots.panel_permissions) is that feature's: it plants the row and its types when it is
        // installed and takes them with it when it is removed. This tree is the base's; whatever a feature has taken over is skipped here, and a
        // category left with nothing of the base's is not created. (The rest of this tree that belongs to a feature is moved out feature by feature.)
        $categories = $this->withContributions($categories);

        $declared = $this->declaredByFeatures();

        foreach ($categories as $category) {

            // ✅ Ensure 'types' exists
            if (!isset($category['types'])) continue;

            foreach ($category['types'] as $type => $typeData) {
                $categoryName = $category['name'];

                $hasOwn = false;
                foreach ($category['permissions'] as $perm) {
                    foreach ($this->slugsFor($perm, $type) as $candidate) {
                        if (! isset($declared[$candidate])) {
                            $hasOwn = true;
                            break 2;
                        }
                    }
                }
                if (! $hasOwn) {
                    continue;
                }
                $categorySlug = $categoryName;

                DB::table('role_categories')->updateOrInsert(
                    ['slug' => $categorySlug, 'type' => $type],
                    [
                        'name_en' => $categoryName,
                        'sort' => $typeData['sort'] ?? 0,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]
                );

                $categoryId = DB::table('role_categories')
                    ->where('slug', $categorySlug)
                    ->where('type', $type)
                    ->value('id');

                foreach ($category['permissions'] as $perm) {
                    if (!isset($perm['types'])) continue;

                    foreach ($perm['types'] as $permType => $methods) {
                        if ($permType != $type) continue;

                        foreach ($methods as $method) {
                            if (in_array($method, $perm['except'] ?? [])) continue;

                            $slug = "{$method}-{$perm['key']}";
                            if (isset($declared[$slug])) continue;
                            $name = ucfirst($method) . ' ' . str_replace('-', ' ', $perm['key']);

                            // 🔹 Save category as slug
                            DB::table('admin_permissions')->updateOrInsert(
                                ['slug' => $slug],
                                [
                                    'name' => $name,
                                    'category' => $categorySlug,
                                    'created_at' => now(),
                                    'updated_at' => now(),
                                ]
                            );

                            $permissionId = DB::table('admin_permissions')
                                ->where('slug', $slug)
                                ->value('id');

                            DB::table('permission_types')->updateOrInsert(
                                ['permission_id' => $permissionId, 'type' => $type],
                                [
                                    'created_at' => now(),
                                    'updated_at' => now(),
                                ]
                            );
                        }

                        foreach ($perm['additional'] as $extra) {

                            // Only add this extra if it exists in the current $permType list
                            if (!in_array($extra, $perm['types'][$type] ?? [])) {
                                continue; // skip if this type doesn't have this additional permission
                            }

                            $slug = "{$extra}-{$perm['key']}";
                            if (isset($declared[$slug])) continue;
                            $name = ucfirst(str_replace('-', ' ', $slug));

                            DB::table('admin_permissions')->updateOrInsert(
                                ['slug' => $slug],
                                [
                                    'name' => $name,
                                    'category' => $categorySlug,
                                    'created_at' => now(),
                                    'updated_at' => now(),
                                ]
                            );

                            $permissionId = DB::table('admin_permissions')
                                ->where('slug', $slug)
                                ->value('id');

                            DB::table('permission_types')->updateOrInsert(
                                ['permission_id' => $permissionId, 'type' => $type],
                                [
                                    'created_at' => now(),
                                    'updated_at' => now(),
                                ]
                            );
                        }
                    }
                }
            }
        }
        $lastSort = RoleCategory::where('type', PermissionType::ADMIN->value)->max('sort');
        RoleCategory::updateOrCreate(
            ['name_en' => 'general'],
            ['slug' => 'general', 'sort' => $lastSort + 1]
        );
        DB::table('admin_permissions')
            ->whereNull('category')
            ->update(['category' => 'general']);


        // Re-assert the wildcard: if the '*' row was ever renamed or removed,
        // every admin would be locked out of the dashboard.
        $this->ensureWildcardPermission();

        // Gates enforced by App\Http\Middleware\EnforceResourcePermission.
        // Single source of truth for this seeder and the 2026_09_02 migration:
        // ResourceWriteGateSeeder::GATES.
        ResourceWriteGateSeeder::plant();

        $this->pruneRetiredPermissions();

        // this seeder truncated permission_types: give back the types of the permissions the enabled features planted themselves
        [$modulesPath, $statusesFile] = $this->featureRoots();
        (new \App\Features\PanelSlotsApplier())->restoreEnabledTypes($modulesPath, $statusesFile);
        // granted first: giveBackLiveTypes plants country/region rows, and a permission that holds one would look "typed by the rebuild" and lose its admin type
        $this->giveBackGrantedTypes($grantedTypes);
        $this->giveBackLiveTypes($liveTypes);

        $this->flushCachedAdminPermissions();
    }

    /**
     * Deletes the RETIRED_SLUGS rows (the base's, and the ones the features retired: FeatureRegistrations::retiredPermissions) and their grants, nothing else.
     *
     * Anything this seeder does not declare - a gate a migration added, another
     * seeder's slugs - is left exactly as it is.
     * MigrationOwnedPermissionsSurviveTheSeederTest replays every permission
     * migration followed by this seeder and fails if a live gate is gone.
     */
    private function pruneRetiredPermissions(): void
    {
        $doomedIds = DB::table('admin_permissions')
            ->whereIn('slug', array_merge(self::RETIRED_SLUGS, \App\Support\FeatureRegistrations::retiredPermissionSlugs()))
            ->pluck('id');

        if ($doomedIds->isEmpty()) {
            return;
        }

        // Drop the pivot rows in the same breath, otherwise every run leaves
        // orphaned admin_role_permissions behind (they pile
        // up on a long-lived install).
        DB::table('admin_role_permissions')->whereIn('permission_id', $doomedIds)->delete();
        DB::table('admin_permissions')->whereIn('id', $doomedIds)->delete();
    }

    /**
     * The '*' wildcard row is the platform-admin bypass the whole panel depends on
     * (Encore Permission middleware + AdminRbacGuard::isSuper). If the row was
     * ever renamed/removed, every admin is locked out of the dashboard.
     * Re-assert it and its links to the canonical super roles on every run —
     * idempotent.
     */
    private function ensureWildcardPermission(): void
    {
        DB::table('admin_permissions')->updateOrInsert(
            ['slug' => '*'],
            [
                'name' => 'All permission',
                'http_method' => '',
                'http_path' => '*',
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );

        $permissionId = DB::table('admin_permissions')->where('slug', '*')->value('id');

        $superRoleIds = DB::table('admin_roles')
            ->whereIn('slug', ['developer', 'admin', 'administrator'])
            ->pluck('id');

        foreach ($superRoleIds as $roleId) {
            DB::table('admin_role_permissions')->updateOrInsert(
                ['role_id' => $roleId, 'permission_id' => $permissionId],
                ['created_at' => now(), 'updated_at' => now()]
            );
        }
    }

    /** the base's own tree: the categories and gates the base plants on a base installed alone */
    private function baseCategories(): array
    {
        $defaultMethods = ['browse', 'create', 'delete', 'edit', 'show'];

        $categories = [
            [
                'name' => 'Dashboard',
                'sort' => 1,
                'types' => [
                    PermissionType::ADMIN->value => ['sort' => 1],
                ],
                'permissions' => [
                    [
                        'key' => 'dashboard',
                        'except' => ['create', 'edit', 'delete', 'show'],
                        'additional' => [],
                        'types' => [
                            PermissionType::ADMIN->value => ['browse'],
                        ],
                    ],
                ],
            ],
            [
                'name' => 'users',
                'sort' => 11,
                'types' => [
                    PermissionType::ADMIN->value => ['sort' => 11],
                ],
                'permissions' => [
                    ['key' => 'deleted-accounts', 'except' => ['create', 'edit', 'delete', 'show'], 'additional' => ['delete-user-account-switch', 'restore-user-account-switch'], 'types' => [
                        PermissionType::ADMIN->value => ['browse', 'delete-user-account-switch', 'restore-user-account-switch'],
                    ],],
                    // the users screen's own switches; the ones a feature adds to it are
                    // declared by those features (their feature.json panel_permissions)
                    ['key' => 'users', 'except' => [], 'additional' => [], 'types' => [
                        PermissionType::ADMIN->value => ['browse', 'create', 'edit', 'delete', 'show'],
                    ],],
                    ['key' => 'bans', 'except' => ['show', 'edit'], 'additional' => [], 'types' => [
                        PermissionType::ADMIN->value => ['browse', 'create', 'delete'],
                    ],],
                    ['key' => 'delete-account-details', 'except' => [], 'additional' => [], 'types' => [
                        PermissionType::ADMIN->value => $defaultMethods,
                    ],],
                    ['key' => 'users-devices', 'except' => ['create', 'edit', 'delete', 'show'], 'additional' => [], 'types' => [
                        PermissionType::ADMIN->value => ['browse'],
                    ],],
                    // سجل مكافآت المستخدمين: the reward ledger screen, browse only
                    ['key' => 'user-rewards-history', 'except' => ['create', 'edit', 'delete', 'show'], 'additional' => [], 'types' => [
                        PermissionType::ADMIN->value => ['browse'],
                    ],],
                    // users-grid row action (soft-delete + restore)
                    ['key' => 'action-trashed', 'except' => ['browse', 'create', 'delete', 'show'], 'additional' => [], 'types' => [
                        PermissionType::ADMIN->value => ['edit'],
                    ],],

                ],
            ],
            // The features' categories are planted by the features
            // themselves with their gates (feature.json panel_permissions: the role screen's tab comes with the first gate of the category).
            [
                'name' => 'Employees and Permissions',
                'sort' => 39,
                'types' => [
                    PermissionType::ADMIN->value => ['sort' => 39],
                ],
                'permissions' => [
                    ['key' => 'auth-users', 'except' => [], 'additional' => [], 'types' => [
                        PermissionType::ADMIN->value => $defaultMethods,
                    ],],
                    ['key' => 'roles', 'except' => [], 'additional' => [], 'types' => [
                        PermissionType::ADMIN->value => $defaultMethods,
                    ],],
                    // admin-users is declared by the entities
                ],
            ],
            [
                'name' => 'System Settings',
                'sort' => 42,
                'types' => [
                    PermissionType::ADMIN->value => ['sort' => 42],
                ],
                'permissions' => [
                    ['key' => 'page', 'except' => [], 'additional' => [], 'types' => [
                        PermissionType::ADMIN->value => $defaultMethods,
                    ],],
                    ['key' => 'updates', 'except' => [], 'additional' => [], 'types' => [
                        PermissionType::ADMIN->value => $defaultMethods,
                    ],],
                    ['key' => 'update_setting_button', 'except' => ['browse', 'create', 'delete', 'show'], 'additional' => [], 'types' => [
                        PermissionType::ADMIN->value => ['edit'],
                    ],],
                    ['key' => 'app-feature', 'except' => ['create', 'delete', 'show'], 'additional' => [], 'types' => [
                        PermissionType::ADMIN->value => ['browse', 'edit'],
                    ],],
                    ['key' => 'settings', 'except' => [], 'additional' => [], 'types' => [
                        PermissionType::ADMIN->value => $defaultMethods,
                    ],],
                    ['key' => 'language', 'except' => [], 'additional' => [], 'types' => [
                        PermissionType::ADMIN->value => $defaultMethods,
                    ],],
                    // I18N-5: the translation screens, written by hand. Each verb is its own gate: editing a text, moving a sheet in or out, and
                    // deleting a language are three different powers (the delete is for the customer's super admin only). Slugs: browse-translations,
                    // edit-translations, export-translations, import-translations, languages-delete-translations.
                    ['key' => 'translations', 'except' => [], 'additional' => [], 'types' => [
                        PermissionType::ADMIN->value => ['browse', 'edit', 'export', 'import', 'languages-delete'],
                    ],],
                ],
            ],
            [
                'name' => 'Default App Screen Settings',
                'sort' => 50,
                'types' => [
                    PermissionType::ADMIN->value => ['sort' => 50],
                ],
                'permissions' => [
                    ['key' => 'default-screen-settings', 'except' => ['create', 'delete', 'show'], 'additional' => [], 'types' => [
                        PermissionType::ADMIN->value => ['browse', 'edit'],
                    ],],
                ],
            ],
            [
                'name' => 'Notifications',
                'sort' => 52,
                'types' => [
                    PermissionType::ADMIN->value => ['sort' => 52],
                ],
                'permissions' => [
                    // Templates page (NotificationsTemplatesController,
                    // permission_name = 'notification').
                    ['key' => 'notification', 'except' => [], 'additional' => [], 'types' => [
                        PermissionType::ADMIN->value => $defaultMethods,
                    ],],
                    // Aggregated settings page (NotificationSettingsController).
                    ['key' => 'notification-setting', 'except' => ['create', 'delete', 'show'], 'additional' => [], 'types' => [
                        PermissionType::ADMIN->value => ['browse', 'edit'],
                    ],],
                ],
            ],
        ];

        return $categories;
    }

    /**
     * Every slug the BASE plants on a base installed alone: this tree, the write gates of the base's own pages, and the wildcard. A row in
     * admin_permissions that is none of these and that no installed feature declares is a stale one (a feature that is gone left it): the
     * role form and the menu picker do not offer it.
     *
     * @return array<string,true>
     */
    public static function baseSlugs(): array
    {
        $seeder = new self();
        $out = ['*' => true];
        foreach ($seeder->baseCategories() as $category) {
            foreach ($category['permissions'] as $perm) {
                foreach (array_keys($perm['types'] ?? []) as $type) {
                    foreach ($seeder->slugsFor($perm, (string) $type) as $slug) {
                        $out[$slug] = true;
                    }
                }
            }
        }
        foreach (ResourceWriteGateSeeder::GATES as $key => [, $verbs]) {
            foreach ($verbs as $verb) {
                $out["{$verb}-{$key}"] = true;
            }
        }

        return $out;
    }

    /** @return array{0:string,1:string} where the enabled features are read from (a test points it at a throw-away folder) */
    /** @return array<string,true> every slug a feature.json declares in slots.panel_permissions */
    private function declaredByFeatures(): array
    {
        $out = [];
        foreach (\App\Features\PanelMenuGate::manifests($this->featureRoots()[0]) as $manifest) {
            foreach ((array) ($manifest['slots']['panel_permissions'] ?? []) as $gate) {
                if (is_string($gate['key'] ?? null)) {
                    $out[$gate['key']] = true;
                }
            }
        }

        return $out;
    }

    /** @return list<string> the slugs one tree entry plants for a portal role */
    /** @var list<callable(): array<string, array{types?: array<string, array<string, int>>, permissions?: array<string, array<string, list<string>>>}>> */
    private static array $contributors = [];

    /**
     * A feature that owns a permission TYPE (a portal's account type) adds it to the base's categories from its provider:
     * [category name => ['types' => [type => ['sort' => n]], 'permissions' => [key => [type => [methods]]]]]. Only categories and
     * permission keys the base already lists are extended; the base itself names no type but the platform admin's.
     *
     * @param callable(): array<string, array<string, mixed>> $contributor
     */
    public static function contribute(callable $contributor, ?string $owner = null): void
    {
        // one entry per owner: the provider registers at boot and the installer registers again before it seeds (the process that enabled the module booted without it)
        if ($owner !== null) {
            self::$contributors[$owner] = $contributor;

            return;
        }
        self::$contributors[] = $contributor;
    }

    /** true when the feature that owns a permission type registered its contribution in this process */
    public static function hasContributor(string $owner): bool
    {
        return isset(self::$contributors[$owner]);
    }

    /** @return array{types: list<array<string,mixed>>, categories: list<array<string,mixed>>} the rows of every type that is not the admin's */
    private function liveNonAdminTypes(): array
    {
        return [
            'types' => DB::table('permission_types')->where('type', '<>', PermissionType::ADMIN->value)->get()->map(fn ($r) => (array) $r)->all(),
            'categories' => DB::table('role_categories')->where('type', '<>', PermissionType::ADMIN->value)->get()->map(fn ($r) => (array) $r)->all(),
        ];
    }

    /**
     * The types of every permission somebody holds (a role or an account), and every role category, as they stand before the rebuild. A server that
     * ran as one application holds grants of features this process has not registered (not installed yet, or its install refused): the rebuild cannot
     * name their types and must not leave a granted permission with none, which would take it off the role screen.
     *
     * @return array{types: list<array<string,mixed>>, categories: list<array<string,mixed>>}
     */
    private function grantedTypesOfLivePermissions(): array
    {
        $granted = DB::table('admin_role_permissions')->select('permission_id')->union(DB::table('admin_user_permissions')->select('permission_id'));

        return [
            'types' => DB::table('permission_types')->whereIn('permission_id', $granted)->get()->map(fn ($r) => (array) $r)->all(),
            'categories' => DB::table('role_categories')->get()->map(fn ($r) => (array) $r)->all(),
        ];
    }

    /**
     * A granted permission that has no type at all after the rebuild gets the types it had, and its role category tab comes back with them. A
     * permission the rebuild or a feature gave a type of its own (even a different one) is not touched, and one that was retired (its row and grants
     * gone) is not brought back.
     *
     * @param array{types: list<array<string,mixed>>, categories: list<array<string,mixed>>} $was
     */
    private function giveBackGrantedTypes(array $was): void
    {
        $category = fn (int $id) => DB::table('admin_permissions')->where('id', $id)->value('category');
        foreach ($was['types'] as $row) {
            $id = (int) $row['permission_id'];
            $slug = $category($id);
            if ($slug === null || DB::table('permission_types')->where('permission_id', $id)->exists()) {
                continue;
            }
            unset($row['id']);
            DB::table('permission_types')->insert($row);
            foreach ($was['categories'] as $tab) {
                if ($tab['slug'] === $slug && $tab['type'] === $row['type'] && ! DB::table('role_categories')->where(['slug' => $slug, 'type' => $row['type']])->exists()) {
                    unset($tab['id']);
                    DB::table('role_categories')->insert($tab);
                }
            }
        }
    }

    /** @param array{types: list<array<string,mixed>>, categories: list<array<string,mixed>>} $live */
    private function giveBackLiveTypes(array $live): void
    {
        foreach ($live['categories'] as $row) {
            unset($row['id']);
            if (! DB::table('role_categories')->where(['slug' => $row['slug'], 'type' => $row['type']])->exists()) {
                DB::table('role_categories')->insert($row);
            }
        }
        foreach ($live['types'] as $row) {
            if (! DB::table('admin_permissions')->where('id', $row['permission_id'])->exists()) {
                continue;
            }
            unset($row['id']);
            if (! DB::table('permission_types')->where(['permission_id' => $row['permission_id'], 'type' => $row['type']])->exists()) {
                DB::table('permission_types')->insert($row);
            }
        }
    }

    private function withContributions(array $categories): array
    {
        foreach (self::$contributors as $contributor) {
            foreach ($contributor() as $name => $extra) {
                foreach ($categories as &$category) {
                    if ($category['name'] !== $name) {
                        continue;
                    }
                    $category['types'] = array_merge($category['types'] ?? [], $extra['types'] ?? []);
                    foreach ($category['permissions'] as &$perm) {
                        if (isset($extra['permissions'][$perm['key']])) {
                            $perm['types'] = array_merge($perm['types'] ?? [], $extra['permissions'][$perm['key']]);
                        }
                    }
                    unset($perm);
                }
                unset($category);
            }
        }

        return $categories;
    }

    private function slugsFor(array $perm, string $type): array
    {
        $slugs = [];
        foreach (($perm['types'][$type] ?? []) as $method) {
            if (! in_array($method, $perm['except'] ?? [], true)) {
                $slugs[] = "{$method}-{$perm['key']}";
            }
        }
        foreach (($perm['additional'] ?? []) as $extra) {
            if (in_array($extra, $perm['types'][$type] ?? [], true)) {
                $slugs[] = "{$extra}-{$perm['key']}";
            }
        }

        return $slugs;
    }

    protected function featureRoots(): array
    {
        return [base_path('Modules'), (string) config('modules.activators.file.statuses-file', base_path('modules_statuses.json'))];
    }

    /**
     * App\Models\Admin caches allPermissions() per admin (versioned keys, see
     * HasPermissions) — a permission reshuffle here would otherwise be
     * invisible (or, worse, an empty set cached during the run would stick
     * around and lock the panel). Bump the global version + drop legacy keys.
     */
    private function flushCachedAdminPermissions(): void
    {
        \App\Models\Admin::flushAllCachedPermissions();

        foreach (DB::table('admin_users')->pluck('id') as $id) {
            \Cache::forget("user_permissions_{$id}");
            \Cache::forget("admin_user_permissions_{$id}");
        }
    }
}
