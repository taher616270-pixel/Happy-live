<?php

declare(strict_types=1);

namespace App\Features;

use App\Services\SettingsService;
use App\Support\SchemaProbe;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * S4: what a feature's feature.json says about the admin panel (slots.panel_menu, panel_permissions,
 * panel_settings) becomes rows when the feature is installed.
 *
 * INSERT-IF-MISSING, and only what the feature plants itself is the feature's:
 *  - a row that was there before (the base owns it, or another feature) is skipped and never claimed;
 *  - a row the feature planted is recorded in feature_panel_rows; the next install does not plant a permission or
 *    a setting a second time, so one an admin deleted stays deleted. A MENU row is different: seeders truncate and
 *    rebuild admin_menu (ids are reused), so a record counts only while a row with the same uri exists, and a
 *    menu row that is gone is planted again;
 *  - permission_types and the grant to a portal role are written only for a permission this call created.
 *
 * panel_menu: section {title|section_key, icon?, after?, uri?, children:[{title|label_key, uri|screen, permission?, icon?, platform_only?}]}
 *   platform_only: true on a child (no permission needed): the sidebar draws it for the platform administrator only (the administrator role or the '*' grant), see MenuVisibility
 * panel_permissions: {key, legacy?, name?, name_ar?, category?, category_sort?, default_positions?}. The role screen's tabs are role_categories rows: the
 * category of a permission gets its tab (one per portal role) when the feature plants it, at category_sort (default: after the last one), and
 * PermissionTypeSeeder's rebuild gets the tabs of the enabled features back through restoreEnabledTypes(). An old row of the same slug that no
 * feature recorded and that no portal role holds (planted by a base migration, hidden from the role screen) is adopted: recorded, categorised, typed. A new key must start with
 *   "<slug>."; legacy:true keeps an old slug and is accepted only from a signed first-party module (the signature of the catalogue is the review).
 *   A key is [a-z0-9][a-z0-9._-]*, so "*" and any wildcard are refused here, whatever the validator said.
 * panel_settings: {key, default, guarded?, legacy?}: `settings` row feature.<slug>.<key>, or a `configs` row for a
 *   legacy key of a signed first-party module. A key a feature declared sensitive (registerSensitiveWords) is refused
 *   even without guarded:true. A null default seeds nothing.
 *
 * Everything is checked before the first write; every refusal is a FeatureInstallRefused and writes nothing.
 * Removing a feature deletes nothing: PanelMenuGate hides the recorded menu rows while the module is off.
 */
final class PanelSlotsApplier
{
    /** the Modules/ folder to read a feature's lang files from (the installer's own; null = the app's Modules/) */
    public function __construct(private readonly ?string $modulesPath = null)
    {
    }

    private const SETTING_KEY = '/^[a-z0-9_-]+(\.[a-z0-9_-]+)*$/D';
    private const PERMISSION_SLUG = '/^[a-z0-9][a-z0-9._-]{0,190}$/D';
    /** a legacy slug a signed first-party module declares may carry capitals: the roles already hold it spelled exactly so */
    private const LEGACY_PERMISSION_SLUG = '/^[A-Za-z0-9][A-Za-z0-9._-]{0,190}$/D';
    /** a path, optionally with one ?tab=<name> (a tab of a base screen, such as settings?tab=workSettings) */
    private const MENU_URI = '/^(?!.*\.\.)[A-Za-z0-9_.\/-]{1,255}(\?tab=[A-Za-z0-9_-]{1,64})?$/D';
    /** @var array<string, list<string>> owner => whole words of a key (split on . _ -) a feature declared sensitive */
    private static array $sensitiveWords = [];

    /** @var array<string, list<string>> owner => fragments that make a key sensitive wherever they sit */
    private static array $sensitiveFragments = [];

    /**
     * A feature declares the words that make a panel setting key sensitive (the installer refuses to seed such a key for another
     * feature). The base names none: with no feature declaring any, no key is refused for its name. Call it from the provider's register().
     *
     * @param  list<string>  $words      whole words of a key
     * @param  list<string>  $fragments  substrings that count wherever they sit
     */
    public static function registerSensitiveWords(string $owner, array $words, array $fragments = []): void
    {
        self::$sensitiveWords[$owner] = array_map('strtolower', $words);
        self::$sensitiveFragments[$owner] = array_map('strtolower', $fragments);
    }
    private const MAX = ['title' => 50, 'icon' => 50, 'name' => 255, 'name_ar' => 255, 'category' => 255, 'permission' => 255, 'value' => 65535];

    /** @var array{permissions:string[],settings:string[]}|null */
    private static ?array $legacy = null;

    /** @var array{permissions:string[],settings:string[]}|null the legacy names the signed first-party modules keep, read once */
    private static ?array $signedLegacy = null;

    /** @var array{permissions:string[],settings:string[]} the legacy names the manifest being read keeps (empty unless it is a signed first-party module) */
    private array $declared = ['permissions' => [], 'settings' => []];

    /** why the manifest being read is not a signed first-party module (null when it is), so a refused legacy slug says the real cause */
    private ?string $notSignedBecause = null;

    /** the table the readiness check asks about; a test points it at a name that does not exist instead of renaming the shared table */
    private static string $readyTable = 'feature_panel_rows';


    /** permission => role slugs an upgrade left alone (see apply()); filled by the last apply()/plan() */
    private array $withheld = [];

    /** types added to a permission the feature planted earlier (a portal arrived since): the permission cache must be flushed for them too */
    private int $typesAdded = 0;

    /** "permission:slug" of the names renamed by the last apply()/plan() */
    private array $renamed = [];

    /** @return list<string> */
    public function renamed(): array
    {
        return $this->renamed;
    }

    /**
     * @param bool $upgrade feature:upgrade on a server that already runs the feature: a new section goes to the END of its level
     *                      (no row already there is moved; appgo:sync-menu-order puts it in its place), and a permission is
     *                      added with its types but granted to no existing role (who gets it is the server owner's decision)
     * @return array{menu:int,permissions:int,settings:int} how many rows were NEW
     */
    public function apply(array $manifest, string $slug, bool $upgrade = false): array
    {
        [$menu, $perms, $settings] = $this->parse($manifest, $slug);

        $this->withheld = [];
        $this->typesAdded = 0;
        $this->renamed = [];
        $new = ['menu' => 0, 'permissions' => 0, 'settings' => 0];
        DB::transaction(function () use ($slug, $menu, $perms, $settings, $upgrade, &$new): void {
            $new['menu'] = $this->writeMenu($slug, $menu, $upgrade);
            $new['permissions'] = $this->writePermissions($slug, $perms, $upgrade);
            $new['settings'] = $this->writeSettings($slug, $settings);
        });

        if ($new['permissions'] > 0 || $this->typesAdded > 0) {
            \App\Models\Admin::flushAllCachedPermissions();
        }
        PanelMenuGate::forget();

        return $new;
    }

    /**
     * feature:upgrade, dry-run: what apply() would plant now that the manifest may have grown since the install, and which
     * recorded rows the manifest no longer names. Runs apply() inside a transaction that is rolled back, so the answer is exactly
     * what apply() would do. Nothing in the report is ever deleted.
     *
     * @return array{plant:list<string>,gone:list<string>,withheld:list<string>,renamed:list<string>} "kind:key" lines; withheld = "permission -> role"
     */
    public function plan(array $manifest, string $slug): array
    {
        [$menu, $perms, $settings] = $this->parse($manifest, $slug);
        $recorded = fn (): array => DB::table('feature_panel_rows')->where('feature_slug', $slug)->get(['kind', 'ref_key'])
            ->map(fn ($r) => $r->kind . ':' . $r->ref_key)->all();

        $before = $recorded();
        $this->withheld = [];
        $this->renamed = [];
        DB::beginTransaction();
        try {
            $this->writeMenu($slug, $menu, true);
            $this->writePermissions($slug, $perms, true);
            $this->writeSettings($slug, $settings);
            $after = $recorded();
        } finally {
            DB::rollBack();
        }

        $wanted = [];
        foreach ($menu as $s) {
            if ($s['uri'] !== null && $s['children'] === []) {
                $wanted[] = 'menu:' . $s['uri'];

                continue;
            }
            $wanted[] = 'menu:section:' . $s['title'];
            foreach ($s['children'] as $c) {
                $wanted[] = 'menu:' . $c['uri'];
            }
        }
        foreach ($perms as $p) {
            $wanted[] = 'permission:' . $p['slug'];
        }
        foreach ($settings as $st) {
            $wanted[] = 'setting:' . $st['key'];
        }

        return ['plant' => array_values(array_diff($after, $before)), 'gone' => array_values(array_diff($before, $wanted)), 'withheld' => $this->withheld, 'renamed' => $this->renamed];
    }

    /**
     * Every refusal apply() would raise for this manifest, without writing anything (FeatureInstaller::plan calls it
     * before the first migration, so a refused slot never leaves a half-installed feature behind).
     *
     * @return list<string> empty when apply() would accept the manifest
     */
    public function problems(array $manifest, string $slug): array
    {
        try {
            $this->parse($manifest, $slug);
        } catch (FeatureInstallRefused $e) {
            return [$e->getMessage()];
        }

        return [];
    }

    /**
     * The uris the manifest's panel_menu names (leaf screens resolved through panel_screens) and the titles of its sections that have children.
     *
     * @return array{0:list<string>,1:list<string>}
     */
    private function menuKeysOf(array $manifest): array
    {
        $slots = (array) ($manifest['slots'] ?? []);
        $pathOf = [];
        foreach ((array) ($slots['panel_screens'] ?? []) as $sc) {
            if (is_array($sc) && is_string($sc['id'] ?? null) && is_string($sc['path'] ?? null)) {
                $pathOf[$sc['id']] = ltrim($sc['path'], '/');
            }
        }
        $uris = [];
        $sections = [];
        foreach ((array) ($slots['panel_menu'] ?? []) as $sec) {
            if (! is_array($sec)) {
                continue;
            }
            if (is_string($sec['uri'] ?? null)) {
                $uris[] = ltrim($sec['uri'], '/');
            }
            foreach ((array) ($sec['children'] ?? []) as $c) {
                $u = is_array($c) ? ($c['uri'] ?? (isset($c['screen']) && is_string($c['screen']) ? ($pathOf[$c['screen']] ?? null) : null)) : null;
                if (is_string($u) && $u !== '') {
                    $uris[] = ltrim($u, '/');
                }
            }
            if (is_string($sec['title'] ?? null) && ! empty($sec['children'])) {
                $sections[] = $sec['title'];
            }
        }

        return [$uris, $sections];
    }

    /**
     * feature:upgrade: a menu row this feature planted and its feature.json no longer names goes (with the role links to it), and so does a section of
     * it left empty. The rule: what the code dropped is deleted, what it added goes below, the admin arranges the rest. A row stays when it
     * is not the row that was recorded (an id reused after a menu rebuild), when another installed feature names or recorded the same uri, and a
     * section stays while any child is left in it (the admin may have moved other pages there). Permissions and settings are never touched here.
     *
     * @param list<array> $others the manifests of the other installed features
     * @return list<string> "menu:<uri>" / "menu:section:<title>" lines it deleted (apply) or would delete
     */
    public function prune(array $manifest, string $slug, array $others, bool $apply): array
    {
        [$wantedUris, $wantedSections] = $this->menuKeysOf($manifest);
        $theirs = [];
        foreach ($others as $o) {
            $theirs = array_merge($theirs, $this->menuKeysOf((array) $o)[0]);
        }
        $leafIds = [];   // admin_menu ids of leaves to delete
        $leafKeys = [];  // their recorded uris
        $sectionRecs = [];
        $dead = [];      // records whose row is gone: dropped, nothing else touched
        foreach (DB::table('feature_panel_rows')->where(['feature_slug' => $slug, 'kind' => 'menu'])->get(['ref_key', 'ref_id']) as $rec) {
            $key = (string) $rec->ref_key;
            if (str_starts_with($key, 'section:')) {
                if (! in_array(substr($key, 8), $wantedSections, true) && $rec->ref_id !== null) {
                    $sectionRecs[$key] = (int) $rec->ref_id;
                }

                continue;
            }
            if (in_array($key, $wantedUris, true)
                || in_array($key, $theirs, true)
                || DB::table('feature_panel_rows')->where(['kind' => 'menu', 'ref_key' => $key])->where('feature_slug', '!=', $slug)->exists()) {
                continue;
            }
            $id = $rec->ref_id === null ? null : DB::table('admin_menu')->where(['id' => $rec->ref_id, 'uri' => $key])->value('id');
            if ($id === null) {
                $dead[] = $key;
            } else {
                $leafIds[] = (int) $id;
                $leafKeys[] = $key;
            }
        }

        // a section of it goes only when nothing is left in it after those leaves (the admin may have moved other pages there)
        $sectionIds = [];
        foreach ($sectionRecs as $key => $id) {
            $row = DB::table('admin_menu')->where(['id' => $id, 'parent_id' => 0])->whereNull('uri')->exists();
            if ($row && array_diff(DB::table('admin_menu')->where('parent_id', $id)->pluck('id')->map(fn ($v) => (int) $v)->all(), $leafIds) === []) {
                $sectionIds[$key] = $id;
            } elseif (! $row) {
                $dead[] = $key;
            }
        }

        $lines = array_merge(array_map(fn ($k) => 'menu:' . $k, $leafKeys), array_map(fn ($k) => 'menu:' . $k, array_keys($sectionIds)));
        if (! $apply) {
            return $lines;
        }

        DB::transaction(function () use ($slug, $leafIds, $leafKeys, $sectionIds, $dead): void {
            $ids = array_merge($leafIds, array_values($sectionIds));
            if ($ids !== []) {
                if (Schema::hasTable('admin_role_menu')) {
                    DB::table('admin_role_menu')->whereIn('menu_id', $ids)->delete();
                }
                DB::table('admin_menu')->whereIn('id', $ids)->delete();
            }
            $keys = array_merge($leafKeys, array_keys($sectionIds), $dead);
            if ($keys !== []) {
                DB::table('feature_panel_rows')->where(['feature_slug' => $slug, 'kind' => 'menu'])->whereIn('ref_key', $keys)->delete();
            }
        });
        PanelMenuGate::forget();

        return $lines;
    }

    /** @return array{0:array,1:array,2:array} menu rows, permission rows, setting rows - or a FeatureInstallRefused */
    private function parse(array $manifest, string $slug): array
    {
        $slots = (array) ($manifest['slots'] ?? []);
        $this->declare($manifest, $slug);
        $waiting = (new PanelScreensRegistrar(FeatureRegistry::make()))->awaiting((array) ($slots['panel_screens'] ?? []));
        $this->assertReady($slug, ! empty($slots['panel_menu']) || ! empty($slots['panel_permissions']) || ! empty($slots['panel_settings']));

        return [
            $this->menuRows((array) ($slots['panel_menu'] ?? []), (array) ($slots['panel_screens'] ?? []), $waiting),
            $this->permissionRows((array) ($slots['panel_permissions'] ?? []), $slug),
            $this->settingRows((array) ($slots['panel_settings'] ?? []), $slug),
        ];
    }

    /**
     * feature:remove: nothing of an uninstalled feature appears in the panel. Its own menu rows go (the uris its feature.json names, and the
     * rows it recorded when they still are the rows it planted), the role links to them, and a section of it left without children. A menu
     * row is not anyone's data: reinstalling plants it again. Tables, permissions and settings stay.
     *
     * A uri that a feature in $stillInstalled names or recorded stays, with its role links (an add-on taken into its parent: the parent's page
     * now), the same rule prune() and the permissions below follow.
     *
     * Its permission rows go the same way (with the role and user grants, the types, and the role-form tab that held only them) unless an
     * installed feature still declares the permission; a reinstall plants them again.
     *
     * @param list<array> $stillInstalled the manifests of the other features that stay installed
     * @return int how many menu rows were deleted
     */
    public function remove(array $manifest, string $slug, array $stillInstalled = []): int
    {
        [$uris, $sections] = $this->menuKeysOf($manifest);
        $theirs = [];
        $others = [];
        foreach ($stillInstalled as $other) {
            $theirs = array_merge($theirs, $this->menuKeysOf((array) $other)[0]);
            if (is_string($other['slug'] ?? null) && $other['slug'] !== $slug) {
                $others[] = $other['slug'];
            }
        }
        // a record counts only for a feature that is still installed (an old record of a removed feature protects nothing)
        if ($others !== []) {
            $theirs = array_merge($theirs, DB::table('feature_panel_rows')->where('kind', 'menu')->whereIn('feature_slug', $others)->pluck('ref_key')->map(fn ($v) => (string) $v)->all());
        }
        $theirs = array_flip($theirs);
        $uris = array_values(array_filter(array_unique($uris), fn ($u) => ! isset($theirs[$u])));

        $deleted = 0;
        DB::transaction(function () use ($slug, $uris, $sections, $theirs, &$deleted): void {
            $ids = $uris === [] ? [] : DB::table('admin_menu')->whereIn('uri', $uris)->pluck('id')->map(fn ($v) => (int) $v)->all();
            // ids are reused after a menu rebuild: a record counts only while the row still has the uri it was recorded with
            foreach (DB::table('feature_panel_rows')->where(['feature_slug' => $slug, 'kind' => 'menu'])->get(['ref_key', 'ref_id']) as $rec) {
                if ($rec->ref_id !== null && ! str_starts_with((string) $rec->ref_key, 'section:') && ! isset($theirs[(string) $rec->ref_key])
                    && DB::table('admin_menu')->where(['id' => $rec->ref_id, 'uri' => $rec->ref_key])->exists()) {
                    $ids[] = (int) $rec->ref_id;
                }
            }
            $ids = array_values(array_unique($ids));
            if ($ids !== []) {
                if (Schema::hasTable('admin_role_menu')) {
                    DB::table('admin_role_menu')->whereIn('menu_id', $ids)->delete();
                }
                $deleted = DB::table('admin_menu')->whereIn('id', $ids)->delete();
            }
            // a section of it with no child left (a section another feature also fills stays)
            foreach (array_unique($sections) as $title) {
                foreach (DB::table('admin_menu')->where('parent_id', 0)->where('title', $title)->whereNull('uri')->pluck('id') as $pid) {
                    if (! DB::table('admin_menu')->where('parent_id', $pid)->exists()) {
                        if (Schema::hasTable('admin_role_menu')) {
                            DB::table('admin_role_menu')->where('menu_id', $pid)->delete();
                        }
                        $deleted += DB::table('admin_menu')->where('id', $pid)->delete();
                    }
                }
            }
            DB::table('feature_panel_rows')->where(['feature_slug' => $slug, 'kind' => 'menu'])->delete();
        });
        $this->removePermissions($manifest, $slug, $stillInstalled);
        PanelMenuGate::forget();

        return $deleted;
    }

    private function removePermissions(array $manifest, string $slug, array $stillInstalled): void
    {
        $kept = [];
        foreach ($stillInstalled as $other) {
            foreach ((array) (($other['slots'] ?? [])['panel_permissions'] ?? []) as $g) {
                if (is_array($g) && is_string($g['key'] ?? null)) {
                    $kept[$g['key']] = true;
                }
            }
        }
        $keys = [];
        foreach ((array) (($manifest['slots'] ?? [])['panel_permissions'] ?? []) as $g) {
            if (is_array($g) && is_string($g['key'] ?? null)) {
                $keys[] = $g['key'];
            }
        }
        $keys = array_values(array_unique(array_merge($keys, DB::table('feature_panel_rows')->where(['feature_slug' => $slug, 'kind' => 'permission'])->pluck('ref_key')->all())));
        $gone = array_values(array_filter($keys, fn ($k) => ! isset($kept[$k]) && ! DB::table('feature_panel_rows')->where(['kind' => 'permission', 'ref_key' => $k])->where('feature_slug', '!=', $slug)->exists()));

        DB::transaction(function () use ($slug, $gone): void {
            if ($gone !== []) {
                $rows = DB::table('admin_permissions')->whereIn('slug', $gone)->get(['id', 'category']);
                $ids = $rows->pluck('id')->all();
                if ($ids !== []) {
                    foreach (['admin_role_permissions', 'admin_user_permissions', 'permission_types'] as $links) {
                        if (Schema::hasTable($links)) {
                            DB::table($links)->whereIn('permission_id', $ids)->delete();
                        }
                    }
                    DB::table('admin_permissions')->whereIn('id', $ids)->delete();
                    if (Schema::hasTable('role_categories')) {
                        foreach ($rows->pluck('category')->filter()->unique() as $category) {
                            if (! DB::table('admin_permissions')->where('category', $category)->exists()) {
                                DB::table('role_categories')->where('slug', $category)->delete();
                            }
                        }
                    }
                }
            }
            DB::table('feature_panel_rows')->where(['feature_slug' => $slug, 'kind' => 'permission'])->delete();
        });
        \App\Models\Admin::flushAllCachedPermissions();
    }

    /**
     * After PermissionTypeSeeder truncated permission_types: put back the types of the permissions the ENABLED
     * features planted themselves (recorded, and the row is still the one they planted). Plants nothing else.
     *
     * @return array<string,int> slug => types restored
     */
    public function restoreEnabledTypes(string $modulesPath, string $statusesFile): array
    {
        $enabled = (new ModuleStatuses($statusesFile))->all();
        $out = [];
        foreach (PanelMenuGate::manifests($modulesPath) as $dir => $m) {
            if (($enabled[$dir] ?? false) !== true || ! is_string($m['slug'] ?? null)) {
                continue;
            }
            $m['module'] ??= (string) $dir;
            // one feature the applier refuses (an enabled module that is not a signed first-party one declaring a legacy slug, a position that is not one) gives back no
            // types of its own and says why: it never stops the others, nor the seeding that called this (the whole deploy surface of the database went with it)
            try {
                $out[$m['slug']] = $this->restoreTypes($m, $m['slug']);
            } catch (FeatureInstallRefused $e) {
                $out[$m['slug']] = 0;
                \Illuminate\Support\Facades\Log::warning("PanelSlotsApplier::restoreEnabledTypes skipped '{$m['slug']}': " . $e->getMessage());
            }
        }
        PanelMenuGate::forget();

        return $out;
    }

    private function restoreTypes(array $manifest, string $slug): int
    {
        $n = 0;
        $this->declare($manifest, $slug);
        foreach ($this->permissionRows((array) ($manifest['slots']['panel_permissions'] ?? []), $slug) as $p) {
            $rec = DB::table('feature_panel_rows')->where(['feature_slug' => $slug, 'kind' => 'permission', 'ref_key' => $p['slug']])->first();
            if ($rec === null || $rec->ref_id === null || (int) DB::table('admin_permissions')->where('slug', $p['slug'])->value('id') !== (int) $rec->ref_id) {
                continue;
            }
            $this->ensureCategoryTabs($p);
            foreach ($p['positions'] as $pos) {
                if (! DB::table('permission_types')->where('permission_id', $rec->ref_id)->where('type', $pos)->exists()) {
                    DB::table('permission_types')->insert(['permission_id' => $rec->ref_id, 'type' => $pos, 'created_at' => now(), 'updated_at' => now()]);
                    $n++;
                }
            }
        }

        return $n;
    }

    /** the role screen's tab for the permission's category, one per portal role, when the table exists and the tab is not there (never moves one that is) */
    private function ensureCategoryTabs(array $p): void
    {
        if (! SchemaProbe::hasTable('role_categories')) {
            return;
        }
        foreach ($p['positions'] as $pos) {
            if (DB::table('role_categories')->where('slug', $p['category'])->where('type', $pos)->exists()) {
                continue;
            }
            DB::table('role_categories')->insert([
                'slug' => $p['category'],
                'type' => $pos,
                'name_en' => $p['category'],
                'sort' => $p['category_sort'] ?? ((int) DB::table('role_categories')->where('type', $pos)->max('sort') + 1),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /** the records table is needed only by a feature that declares panel rows: any other installs before the first migrate */
    private function assertReady(string $slug, bool $needsTable): void
    {
        if (! preg_match(FeatureRegistry::SLUG_PATTERN, $slug)) {
            throw new FeatureInstallRefused("'{$slug}' is not a feature slug");
        }
        if ($needsTable && ! SchemaProbe::hasTable(self::$readyTable)) {
            throw new FeatureInstallRefused('The table feature_panel_rows is missing: run php artisan migrate first.');
        }
    }

    // ------------------------------------------------------------------ reading the manifest

    /**
     * @return list<array{title:string,icon:string,after:?string,uri:?string,children:list<array{title:string,uri:string,permission:?string,icon:string}>}>
     */
    private function menuRows(array $sections, array $screens, array $waiting = []): array
    {
        $pathOf = [];
        foreach ($screens as $s) {
            if (is_array($s) && is_string($s['id'] ?? null) && is_string($s['path'] ?? null)) {
                $pathOf[$s['id']] = ltrim($s['path'], '/');
            }
        }
        $out = [];
        foreach ($sections as $i => $s) {
            if (! is_array($s)) {
                throw new FeatureInstallRefused("slots.panel_menu.{$i} must be an object");
            }
            $row = [
                'title' => $this->title($s, 'section_key', "slots.panel_menu.{$i}"),
                'icon' => $this->limited($this->str($s['icon'] ?? null) ?? 'fa-bars', 'icon', "slots.panel_menu.{$i}.icon"),
                'after' => $this->str($s['after'] ?? null),
                'uri' => $this->uri($s['uri'] ?? null, "slots.panel_menu.{$i}.uri"),
                'permission' => $this->str($s['permission'] ?? null),
                'children' => [],
            ];
            if ($row['permission'] === null && $row['uri'] !== null && empty($s['children'])) {
                // the project's permissions are all declared (owner): an item with no grant is shown to every admin
                throw new FeatureInstallRefused("slots.panel_menu.{$i} is a direct menu item (a uri and no children) and needs a permission");
            }
            if ($row['permission'] !== null) {
                // the grant of a direct menu item (uri, no children). On a section that holds children it would gate nothing: each child names its own
                if ($row['uri'] === null || ! empty($s['children'])) {
                    throw new FeatureInstallRefused("slots.panel_menu.{$i}.permission belongs to a direct menu item (a uri and no children); a section's children name their own");
                }
                if (! $this->permissionSlugOk($row['permission'])) {
                    throw new FeatureInstallRefused("slots.panel_menu.{$i}.permission '{$row['permission']}' is not a permission slug");
                }
            }
            foreach ((array) ($s['children'] ?? []) as $j => $c) {
                $at = "slots.panel_menu.{$i}.children.{$j}";
                if (! is_array($c)) {
                    throw new FeatureInstallRefused("{$at} must be an object");
                }
                if (isset($c['screen']) && in_array($c['screen'], $waiting, true)) {
                    // its portal is not installed: no menu row for a screen that has no route

                    continue;
                }
                $uri = $this->uri($c['uri'] ?? null, "{$at}.uri") ?? (isset($c['screen']) && is_string($c['screen']) ? $this->uri($pathOf[$c['screen']] ?? null, "{$at}.screen") : null);
                if ($uri === null) {
                    throw new FeatureInstallRefused("{$at} needs a uri, or a screen that slots.panel_screens defines");
                }
                $perm = $this->str($c['permission'] ?? null);
                if ($perm !== null && ! $this->permissionSlugOk($perm)) {
                    throw new FeatureInstallRefused("{$at}.permission '{$perm}' is not a permission slug");
                }
                $row['children'][] = [
                    'title' => $this->title($c, 'label_key', $at),
                    'uri' => $uri,
                    'permission' => $perm,
                    'icon' => $this->limited($this->str($c['icon'] ?? null) ?? '•', 'icon', "{$at}.icon"),
                ];
            }
            if (! empty($s['children']) && $row['children'] === [] && $row['uri'] === null) { // every child waits: no empty section
                continue;
            }
            $out[] = $row;
        }

        return $out;
    }

    private function uri(mixed $v, string $at): ?string
    {
        $u = $this->str($v);
        if ($u === null) {
            return null;
        }
        $u = ltrim($u, '/');
        if (! preg_match(self::MENU_URI, $u) || $u === '') {
            throw new FeatureInstallRefused("{$at}: '{$u}' is not a panel path (letters, digits, / _ . - only, plus one ?tab=name; no scheme, no '..')");
        }

        return $u;
    }

    /** a literal title, or the translation of a key that really exists; at most 50 characters (admin_menu.title) */
    private function title(array $e, string $keyField, string $at): string
    {
        $t = $this->str($e['title'] ?? null);
        if ($t === null) {
            $key = $this->str($e[$keyField] ?? null);
            if ($key === null) {
                throw new FeatureInstallRefused("{$at} needs a title (or {$keyField})");
            }
            $t = (string) __($key);
            if ($t === $key) {
                throw new FeatureInstallRefused("{$at}.{$keyField}: no translation for '{$key}' (give a literal title, or ship the language file)");
            }
        }

        return $this->limited($t, 'title', "{$at}.title");
    }

    /** the strict lowercase shape, or a capitalised legacy slug a signed first-party module declares (old, exact) */
    private function permissionSlugOk(string $slug): bool
    {
        return preg_match(self::PERMISSION_SLUG, $slug) === 1
            || (preg_match(self::LEGACY_PERMISSION_SLUG, $slug) === 1 && in_array($slug, $this->legacyKeys()['permissions'], true));
    }

    private function limited(string $v, string $what, string $at): string
    {
        if (mb_strlen($v) > self::MAX[$what]) {
            throw new FeatureInstallRefused("{$at}: longer than " . self::MAX[$what] . ' characters');
        }

        return $v;
    }

    /** @return list<array{slug:string,name:string,name_ar:?string,category:string,positions:list<string>}> */
    private function permissionRows(array $perms, string $featureSlug): array
    {
        $legacy = $this->legacyKeys()['permissions'];
        $out = [];
        $this->registerLangNamespace($featureSlug);
        foreach ($perms as $i => $p) {
            $at = "slots.panel_permissions.{$i}";
            $slug = is_array($p) ? $this->str($p['key'] ?? $p['id'] ?? null) : null;
            if ($slug === null || ! $this->permissionSlugOk($slug)) {
                throw new FeatureInstallRefused("{$at}.key must match [a-z0-9][a-z0-9._-]* (a wildcard such as * is never allowed)");
            }
            if (($p['legacy'] ?? false) === true) {
                if (! in_array($slug, $legacy, true)) {
                    throw new FeatureInstallRefused("{$at}: legacy slug '{$slug}' is not declared by a signed first-party module" . ($this->notSignedBecause !== null ? ' (' . $this->notSignedBecause . ')' : ''));
                }
            } elseif (! str_starts_with($slug, $featureSlug . '.')) {
                throw new FeatureInstallRefused("{$at}: '{$slug}' must start with '{$featureSlug}.' (or be a listed legacy slug)");
            }
            $positions = array_values(array_unique(array_map('strval', (array) ($p['default_positions'] ?? ['admin']))));
            // a position no installed feature provides yet takes no default grant (its feature is not here)
            $positions = array_values(array_diff($positions, (new FeaturePortals())->awaitingPositions($positions)));
            foreach ($positions as $pos) {
                if (! in_array($pos, $knownPositions ??= (new FeaturePortals())->positions(), true)) {
                    throw new FeatureInstallRefused("{$at}.default_positions: '{$pos}' is not a position (" . implode('|', $knownPositions) . ')');
                }
            }
            // ONE name: a translation key gives both columns; the old name + name_ar pair is still taken while a feature has it
            [$permName, $permNameAr] = \App\Support\I18n\OneTranslatedName::pair($this->str($p['name'] ?? null) ?? ucfirst(str_replace(['-', '.', '_'], ' ', $slug)), $this->str($p['name_ar'] ?? null));
            $out[] = [
                'slug' => $slug,
                'name' => $this->limited($permName, 'name', "{$at}.name"),
                'name_ar' => $permNameAr === null ? null : $this->limited($permNameAr, 'name_ar', "{$at}.name_ar"),
                'name_declared' => $this->str($p['name'] ?? null) !== null,
                'category' => $this->limited($this->str($p['category'] ?? null) ?? 'general', 'category', "{$at}.category"),
                'category_sort' => isset($p['category_sort']) && is_int($p['category_sort']) ? $p['category_sort'] : null,
                'positions' => $positions,
            ];
        }

        return $out;
    }

    /** @return list<array{table:string,key:string,value:string}> */
    private function settingRows(array $settings, string $slug): array
    {
        $legacyKeys = $this->legacyKeys()['settings'];
        $out = [];
        foreach ($settings as $i => $s) {
            $at = "slots.panel_settings.{$i}";
            $key = is_array($s) ? $this->str($s['key'] ?? null) : null;
            $legacy = is_array($s) && ($s['legacy'] ?? false) === true;
            if ($key === null || strlen($key) > 150 || ! preg_match(self::SETTING_KEY, $key)) {
                throw new FeatureInstallRefused("{$at}.key is not a valid key (lowercase a-z 0-9 _ - segments joined by dots)");
            }
            if ($legacy && ! in_array($key, $legacyKeys, true)) {
                throw new FeatureInstallRefused("{$at}: legacy setting '{$key}' is not declared by a signed first-party module" . ($this->notSignedBecause !== null ? ' (' . $this->notSignedBecause . ')' : ''));
            }
            if (($s['guarded'] ?? false) === true || $this->looksGuarded($key)) {
                throw new FeatureInstallRefused("{$at} ('{$key}') is, or looks like, a guarded setting: a feature cannot seed it");
            }
            $full = $legacy ? $key : "feature.{$slug}.{$key}";
            if (SettingsService::isProtectedSettingKey($full)) {
                throw new FeatureInstallRefused("{$at} ('{$full}') is a protected key");
            }
            $default = $s['default'] ?? null;
            if ($default === null) {
                continue;
            }
            $value = is_bool($default) ? ($default ? '1' : '0') : (is_scalar($default) ? (string) $default : (string) json_encode($default, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            $out[] = ['table' => $legacy ? 'configs' : 'settings', 'key' => $full, 'value' => $this->limited($value, 'value', "{$at}.default")];
        }

        return $out;
    }

    private function looksGuarded(string $key): bool
    {
        if (array_intersect(preg_split('/[._-]+/', strtolower($key)) ?: [], array_merge([], ...array_values(self::$sensitiveWords))) !== []) {
            return true;
        }
        foreach (array_merge([], ...array_values(self::$sensitiveFragments)) as $f) {
            if (str_contains(strtolower($key), $f)) {
                return true;
            }
        }

        return false;
    }

    private function str(mixed $v): ?string
    {
        return is_string($v) && trim($v) !== '' ? trim($v) : null;
    }

    /** test seam: the legacy names a feature.json may keep (null = the ones a signed first-party module declares) */
    public static function useLegacyKeys(?array $keys): void
    {
        self::$legacy = $keys;
        self::$signedLegacy = null;
    }

    /**
     * The old names a feature may keep with legacy:true are the ones the signed first-party modules declare, and only a signed first-party module may
     * (its content matches the catalogue's signature, which is the review); any other module has none, so it cannot plant an
     * arbitrary base permission slug or settings key.
     */
    private function declare(array $manifest, string $slug): void
    {
        $this->declared = ['permissions' => [], 'settings' => []];
        $catalogue = FirstPartyCatalogue::default();
        $module = $manifest['module'] ?? self::folderOf($slug);
        $this->notSignedBecause = null;
        if (! is_string($module) || $module === '') {
            $this->notSignedBecause = "no module folder found for '{$slug}'";

            return;
        }
        if (! $catalogue->has($slug)) {
            $this->notSignedBecause = "'{$slug}' is not a first-party catalogue name";

            return;
        }
        if ($problem = $catalogue->problemInFull($slug, base_path('Modules/' . $module))) {
            $this->notSignedBecause = $problem;

            return;
        }
        if (! $catalogue->isOurRelease($slug, base_path('Modules/' . $module))) {
            $this->notSignedBecause = "'{$slug}' is a local fork (signed by this server's owner, not released by us): it keeps no legacy name";

            return;
        }
        // the names any signed first-party module keeps (a menu row of one feature may point at the permission another keeps); one read
        // of every module per process, the hash of each is the costly part
        self::$signedLegacy ??= $this->signedLegacyKeys($catalogue);
        $this->declared = self::$signedLegacy;
    }

    /**
     * The feature's provider is not booted yet while feature:install runs, so its translation namespace is unknown and a permission named by a
     * key (custom_pages::permissions.browse) would be stored as the key itself. Register the feature's lang folder under its slug first.
     */
    private function registerLangNamespace(string $slug): void
    {
        $root = $this->modulesPath ?? base_path('Modules');
        foreach (glob($root . '/*/feature.json') ?: [] as $file) {
            $m = json_decode((string) file_get_contents($file), true);
            if (is_array($m) && ($m['slug'] ?? null) === $slug) {
                $lang = dirname($file) . '/Resources/lang';
                $loader = app('translator')->getLoader();
                // a namespace already registered (a provider's, or an override) is never replaced
                if (is_dir($lang) && ! isset($loader->namespaces()[$slug])) {
                    $loader->addNamespace($slug, $lang);
                }

                return;
            }
        }
    }

    /** the Modules/ folder of a feature slug, for a manifest that was read from its file and so does not say */
    private static function folderOf(string $slug): ?string
    {
        foreach (glob(base_path('Modules/*/feature.json')) ?: [] as $file) {
            $m = json_decode((string) file_get_contents($file), true);
            if (is_array($m) && ($m['slug'] ?? null) === $slug) {
                return basename(dirname($file));
            }
        }

        return null;
    }

    /** @return array{permissions:string[],settings:string[]} */
    private function signedLegacyKeys(FirstPartyCatalogue $catalogue): array
    {
        $out = ['permissions' => [], 'settings' => []];
        foreach (glob(base_path('Modules/*/feature.json')) ?: [] as $file) {
            $other = json_decode((string) file_get_contents($file), true);
            $otherSlug = is_array($other) ? ($other['slug'] ?? null) : null;
            if (! is_string($otherSlug) || ! $catalogue->has($otherSlug) || ! $catalogue->isOurRelease($otherSlug, dirname($file))) {
                continue;
            }
            foreach (['permissions' => 'panel_permissions', 'settings' => 'panel_settings'] as $kind => $slot) {
                foreach ((array) (($other['slots'] ?? [])[$slot] ?? []) as $item) {
                    $key = is_array($item) ? ($item['key'] ?? $item['id'] ?? null) : null;
                    if (is_array($item) && ($item['legacy'] ?? false) === true && is_string($key)) {
                        $out[$kind][] = $key;
                    }
                }
            }
        }

        return $out;
    }

    /** @return array{permissions:string[],settings:string[]} */
    private function legacyKeys(): array
    {
        return self::$legacy ?? $this->declared;
    }

    // ------------------------------------------------------------------ writing

    private function recorded(string $slug, string $kind, string $key): bool
    {
        return DB::table('feature_panel_rows')->where(['feature_slug' => $slug, 'kind' => $kind, 'ref_key' => $key])->exists();
    }

    private function record(string $slug, string $kind, string $key, ?int $id): void
    {
        DB::table('feature_panel_rows')->updateOrInsert(
            ['feature_slug' => $slug, 'kind' => $kind, 'ref_key' => $key],
            ['ref_id' => $id, 'created_at' => now()],
        );
    }

    private function writeMenu(string $slug, array $sections, bool $upgrade = false): int
    {
        $new = 0;
        foreach ($sections as $s) {
            if ($s['uri'] !== null && $s['children'] === []) {
                $new += $this->plantLeaf($slug, 0, $s['title'], $s['icon'], $s['uri'], $s['permission'], $upgrade ? null : $s['after']);

                continue;
            }
            $parentId = null;
            $ensureParent = function () use (&$parentId, &$new, $slug, $s, $upgrade): int {
                if ($parentId !== null) {
                    return $parentId;
                }
                $parent = $this->sectionOfPages($s) ?? DB::table('admin_menu')->where('parent_id', 0)->where('title', $s['title'])->whereNull('uri')->first();
                if ($parent) {
                    return $parentId = (int) $parent->id;
                }
                $parentId = $this->insertMenu(0, $s['title'], $s['icon'], null, null, $upgrade ? null : $s['after']);
                $this->record($slug, 'menu', 'section:' . $s['title'], $parentId);
                $new++;

                return $parentId;
            };
            foreach ($s['children'] as $c) {
                if (DB::table('admin_menu')->where('uri', $c['uri'])->exists()) {
                    continue; // there already (ours, or not ours): a record whose row is gone is dead, the menu is rebuilt by seeders
                }
                $id = $this->insertMenu($ensureParent(), $c['title'], $c['icon'], $c['uri'], $c['permission'], null);
                $this->record($slug, 'menu', $c['uri'], $id);
                $new++;
            }
        }

        if ($new > 0) {
            PanelSettingsLast::apply(); // the rule: a section ends with its settings page, whichever feature planted it
        }

        return $new;
    }

    /**
     * The section the pages of this manifest section already sit in. The owner renames a section from the panel, so the title of the manifest
     * finds nothing, and a new page must not open a second section under the old name: it goes where its sibling pages are. A page the admin has
     * not moved (arranged = 0) decides first. Null when none of the sibling pages is in the menu under a top-level section.
     */
    private function sectionOfPages(array $s): ?object
    {
        $uris = array_values(array_filter(array_map(fn ($c) => $c['uri'] ?? null, $s['children'])));
        if ($uris === []) {
            return null;
        }
        $q = DB::table('admin_menu as leaf')->join('admin_menu as sec', 'sec.id', '=', 'leaf.parent_id')
            ->whereIn('leaf.uri', $uris)->where('sec.parent_id', 0)->whereNull('sec.uri');
        if (SchemaProbe::hasColumn('admin_menu', 'arranged')) {
            $q->orderBy('leaf.arranged');
        }

        return $q->orderBy('leaf.id')->first(['sec.id as id']);
    }

    private function plantLeaf(string $slug, int $parentId, string $title, string $icon, string $uri, ?string $permission, ?string $after): int
    {
        if (DB::table('admin_menu')->where('uri', $uri)->exists()) {
            return 0;
        }
        $this->record($slug, 'menu', $uri, $this->insertMenu($parentId, $title, $icon, $uri, $permission, $after));

        return 1;
    }

    private function insertMenu(int $parentId, string $title, string $icon, ?string $uri, ?string $permission, ?string $after): int
    {
        $order = (int) DB::table('admin_menu')->where('parent_id', $parentId)->max('order') + 1;
        // once the admin arranged the menu, a new section goes to the end of the level (no anchor, no shifting of his rows)
        $arranged = SchemaProbe::hasColumn('admin_menu', 'arranged') && DB::table('admin_menu')->where('arranged', 1)->exists();
        if ($parentId === 0 && $after !== null && ! $arranged) {
            $anchor = DB::table('admin_menu')->where('parent_id', 0)->where('title', $after)->first();
            if ($anchor) {
                $order = (int) $anchor->order + 1;
                DB::table('admin_menu')->where('parent_id', 0)->where('order', '>=', $order)->increment('order');
            }
        }

        return (int) DB::table('admin_menu')->insertGetId([
            'parent_id' => $parentId,
            'order' => $order,
            'title' => $title,
            'icon' => $icon,
            'uri' => $uri,
            'permission' => $permission,
            'created_at' => now(),
            'updated_at' => now(),
        ] + \App\Support\MenuNewDot::planted());
    }

    /**
     * A permission the feature declares by name keeps that name on a server that planted it earlier under another one (the screen translates
     * the stored text, so a stale English name stays English for good). Only a row THIS feature recorded, and that no other feature records
     * too (a slug two features share would flip between their names on every upgrade); same slug only: no slug, role grant or row is touched.
     * A name still a raw translation key is never written, name_ar only when the feature declares one, and a name the unique column refuses
     * (the database compares without case and trailing spaces) is skipped inside a savepoint. Two reads for the rows and their owners.
     *
     * @param list<array<string,mixed>> $perms
     */
    private function renameDeclared(string $slug, array $perms): void
    {
        $declared = [];
        foreach ($perms as $p) {
            if (($p['name_declared'] ?? false) && ! str_contains($p['name'], '::') && ! str_starts_with($p['name'], 'feature.permissions.')) {
                $declared[$p['slug']] = $p;
            }
        }
        if ($declared === []) {
            return;
        }
        $rows = DB::table('admin_permissions')->whereIn('slug', array_keys($declared))->get(['id', 'slug', 'name', 'name_ar'])->keyBy('slug');
        $owners = [];
        foreach (DB::table('feature_panel_rows')->where('kind', 'permission')->whereIn('ref_key', array_keys($declared))->get(['feature_slug', 'ref_key', 'ref_id']) as $r) {
            $owners[$r->ref_key][$r->feature_slug] = (int) $r->ref_id;
        }
        foreach ($declared as $key => $p) {
            $row = $rows->get($key);
            if ($row === null || array_keys($owners[$key] ?? []) !== [$slug] || $owners[$key][$slug] !== (int) $row->id) {
                continue;
            }
            $nameAr = $p['name_ar'] ?? null;
            if ($row->name === $p['name'] && ($nameAr === null || $row->name_ar === $nameAr)) {
                continue;
            }
            $set = ['name' => $p['name'], 'updated_at' => now()];
            if ($nameAr !== null) {
                $set['name_ar'] = $nameAr;
            }
            try {
                DB::transaction(fn () => DB::table('admin_permissions')->where('id', $row->id)->update($set));
            } catch (\Illuminate\Database\UniqueConstraintViolationException) {
                continue;
            }
            $this->renamed[] = 'permission:' . $key;
        }
    }

    private function writePermissions(string $slug, array $perms, bool $upgrade = false): int
    {
        $new = 0;
        $this->renameDeclared($slug, $perms);
        foreach ($perms as $p) {
            if ($this->recorded($slug, 'permission', $p['slug'])) {
                // planted by us before (maybe deleted since: stays deleted); a position whose portal has arrived since gets its type now
                $this->addArrivedTypes($slug, $p, $upgrade);

                continue;
            }
            $old = DB::table('admin_permissions')->where('slug', $p['slug'])->first(['id']);
            if ($old !== null) {
                if (DB::table('permission_types')->where('permission_id', $old->id)->exists() || DB::table('feature_panel_rows')->where('kind', 'permission')->where('ref_key', $p['slug'])->exists()) {
                    continue; // somebody holds it (a portal role, or another feature): not ours to touch
                }
                // a base migration planted it and nothing shows it: the feature takes it over (category, types), its grants stay as they are
                DB::table('admin_permissions')->where('id', $old->id)->update(['category' => $p['category'], 'updated_at' => now()]);
                $this->record($slug, 'permission', $p['slug'], (int) $old->id);
                foreach ($p['positions'] as $pos) {
                    DB::table('permission_types')->insert(['permission_id' => $old->id, 'type' => $pos, 'created_at' => now(), 'updated_at' => now()]);
                }
                $this->ensureCategoryTabs($p);
                $new++;

                continue;
            }
            // admin_permissions.name is unique too: fall back to the slug when the pretty name is taken
            $name = DB::table('admin_permissions')->where('name', $p['name'])->exists() ? $p['slug'] : $p['name'];
            $id = (int) DB::table('admin_permissions')->insertGetId([
                'name' => $name,
                'slug' => $p['slug'],
                'name_ar' => $p['name_ar'],
                'category' => $p['category'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->record($slug, 'permission', $p['slug'], $id);
            $this->ensureCategoryTabs($p);
            $new++;
            foreach ($p['positions'] as $pos) {
                DB::table('permission_types')->insert(['permission_id' => $id, 'type' => $pos, 'created_at' => now(), 'updated_at' => now()]);
                if ($pos !== 'admin' && $upgrade) {
                    $this->withheld[] = $p['slug'] . ' -> ' . $pos;
                } elseif ($pos !== 'admin') {
                    foreach (DB::table('admin_roles')->where('slug', $pos)->pluck('id') as $roleId) {
                        DB::table('admin_role_permissions')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
                    }
                }
            }
        }

        return $new;
    }

    /** a position the first install left out (its portal was not there) and that is known now: its type is planted, the grant to its role waits for the admin like any upgrade's */
    private function addArrivedTypes(string $slug, array $p, bool $upgrade): void
    {
        $rec = DB::table('feature_panel_rows')->where(['feature_slug' => $slug, 'kind' => 'permission', 'ref_key' => $p['slug']])->first();
        if ($rec === null || $rec->ref_id === null || (int) DB::table('admin_permissions')->where('slug', $p['slug'])->value('id') !== (int) $rec->ref_id) {
            return;
        }
        $this->ensureCategoryTabs($p);
        foreach ($p['positions'] as $pos) {
            if (DB::table('permission_types')->where('permission_id', $rec->ref_id)->where('type', $pos)->exists()) {
                continue;
            }
            DB::table('permission_types')->insert(['permission_id' => $rec->ref_id, 'type' => $pos, 'created_at' => now(), 'updated_at' => now()]);
            $this->typesAdded++;
            if ($pos !== 'admin' && $upgrade) {
                $this->withheld[] = $p['slug'] . ' -> ' . $pos;
            }
        }
    }

    private function writeSettings(string $slug, array $settings): int
    {
        $new = 0;
        foreach ($settings as $s) {
            $col = $s['table'] === 'configs' ? 'name' : 'key';
            if ($this->recorded($slug, 'setting', $s['key']) || DB::table($s['table'])->where($col, $s['key'])->exists()) {
                continue;
            }
            DB::table($s['table'])->insert([$col => $s['key'], 'value' => $s['value'], 'created_at' => now(), 'updated_at' => now()]);
            $this->record($slug, 'setting', $s['key'], null);
            SettingsService::forgetSettingCaches($s['key']);
            $new++;
        }

        return $new;
    }
}
