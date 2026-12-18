<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

/**
 * Rebuilds the admin sidebar with the base's own sections (tree()); a feature plants its section or its rows when it is installed
 * (slots.panel_menu of its feature.json).
 *
 * Replaces the legacy flat menu (everything dumped under one "App" parent) and drops broken entries (percentage-target and ovip have
 * no GET routes; duplicate Dashboard roots).
 *
 * Guarded: skips silently when the new structure is already present (marker = a "Users & Permissions" section row with no uri), so it is safe inside
 * DatabaseSeeder on re-runs. Run standalone to force a rebuild after deleting the marker row.
 */
class AdminMenuRebuildSeeder extends Seeder
{
    /**
     * uri => browse-* gate slug of the page behind it.
     *
     * Canonical permission source for every admin_menu row this seeder
     * creates (both the full truncate/tree() rebuild and ensureSection()
     * back-fills) — kept in sync with
     * 2026_08_16_110000_populate_admin_menu_permission_slugs.php (that
     * migration is a historical, immutable snapshot; this const is the
     * living source new uris must be added to).
     *
     * Root-cause fix (client incident): a fresh-install that
     * copies the `migrations` table as DATA (instead of executing each
     * migration's up()) marks 2026_08_16_110000 "done" without its UPDATE
     * ever touching admin_menu.permission, AND without the truncate/tree()
     * rebuild ever setting it either (it didn't set the column at all) — 134
     * pages silently ended up permission=NULL, invisible to any future
     * non-super role. Setting permission at INSERT time here closes that gap
     * regardless of which migrations happen to have physically executed.
     */
    private const URI_PERMISSION = [
        '/'                               => 'browse-dashboard',
        'users'                           => 'browse-users',
        'user-statistics'                 => 'browse-users',
        'trashed-users'                   => 'browse-deleted-accounts',
        'account-settings'                => 'browse-delete-account-details',
        // The pages of a feature (its sections, its leaves) are planted by that feature's feature.json (panel_menu), not by this seeder.
        // 'targets' / 'unit-target' removed here (retired):
        // both sidebar rows retired, see tree()'s own comment above. The real
        // permission slugs (browse-target, browse-unit-target, ...) are
        // untouched in PermissionTypeSeeder and still enforced by
        // MainController::index() inside each controller regardless of
        // whether a sidebar row exists for it.
        'bans'                            => 'browse-bans',
        'pages'                           => 'browse-page',
        'settings'                        => 'browse-settings',
        'third-party-settings'            => 'browse-settings',
        'languages'                       => 'browse-language',
        'app-features'                    => 'browse-app-feature',
        'default-app-screen-settings'     => 'browse-default-screen-settings',
        'notification-templates'          => 'browse-notification',

        // Added to the menu by their own migrations with a real permission
        // already granted, but never added here — backfillMissingPermissions()
        // only fills a uri it knows about, so all four sat at permission=NULL
        // (an assertMenuIntegrity failure). Slugs are copied
        // verbatim from the migration that created each gate/grant.


    ];

    /**
     * Leaf uris that stay permission=NULL on purpose (binding-only,
     * panel-administration / super surface — AdminRbacGuard's
     * SUPER_ONLY_PREFIXES).
     * assertMenuIntegrity() uses this as the only allowed exceptions.
     */
    private const INTENTIONAL_PERMISSIONLESS_URIS = [
        'auth/users', 'auth/roles', 'auth/logs', 'auth/menu', '/queue-monitor', 'kit-library', 'app-kit-library',
    ];

    public function run()
    {
        $marker = $this->menuIsRebuilt();

        if ($marker) {
            // Menu already rebuilt on this install: don't truncate or touch
            // anything else, just make sure newer sections (added to tree()
            // after that rebuild already ran) exist too.
            // Root-section ORDER is owned by the versioned menu migrations
            // (latest: 2026_08_19_230000_reorder_admin_menu_sections) — the
            // old same-order-as-anchor tricks that lived here would scramble
            // that layout on every db:seed re-run, so they are gone.

            // Menu reorganization:
            // user-scoped settings live with Users, not buried in Settings.
            // (users-settings: retired below, with the other retired rows.)

            // Third Party Settings (single white-label source for Firebase /
            // payments / SMS / stream credentials) must exist on ALREADY-rebuilt
            // installs too — back-fill it under Settings so an operator who set
            // the client up before this row shipped still gets the page without a
            // manual migration. Idempotent: ensureSection skips it if present.
            $this->ensureSection([
                'title' => 'Settings',
                'icon' => 'fa-cogs',
                'children' => ['Third Party Settings' => 'third-party-settings'],
            ]);
            // helpers/* are hard-blocked by StopInProduction on any production
            // install, so they rendered as permanent 403 links. Dev Dashboard
            // (/dev) stays as the single Developer entry.
            $this->removeFromSection('Developer', [
                'helpers/scaffold',
                'helpers/terminal/database',
                'helpers/terminal/artisan',
                'helpers/routes',
            ]);
            $this->ensureSection(self::developerSection());
            $this->applyRetiredMenuRows();
            $this->ensureSection(['title' => 'Settings', 'icon' => 'fa-cogs', 'children' => ['Pages' => 'pages']]);
            // A feature's leaf is planted by its feature.json with its permission. A back-fill here
            // inserted one without a slug, and the integrity check below then refused the whole seed.
            // The 'targets' back-fill that used to live here is retired along with the sidebar row itself
            // (see tree()'s own comment) - it
            // would otherwise resurrect the row 2026_09_24_160000 deletes on
            // every deploy that re-runs this seeder.

            // Notifications section — the templates page
            // moves out of Content and is joined by the new aggregated
            // notification settings page.
            $this->ensureSection(self::notificationsSection());
            $this->removeFromSection('Content', ['notification-templates']);

            // "Admin" becomes "Users & Permissions". The
            // standalone Permissions page leaves the menu (permissions are
            // managed from inside the role create/edit form); Menu moves to
            // Other; Operation Log stays here.
            $this->renameAdminSection();
            $this->moveToSection('For Developers', ['auth/menu']);
            // Everything below only ever existed as a migration, so an install whose menu
            // was rebuilt from tree() never received it. Same class as the
            // third-party-settings gap — back-filled here so it lands on ANY
            // install regardless of which migrations physically executed.
            // Dashboard Appearance is a tab of General Settings, not a menu row of its own
            // (2026_10_24_120000 retires the row on a server that has it).
            $this->retireDeveloperSection();

            // any other page tree() has and this install lacks (a page added after its menu was rebuilt)
            $this->backfillMissingTreeRows();

            $this->backfillMissingPermissions();
            $this->assertMenuIntegrity();
            return;
        }

        DB::table('admin_menu')->truncate();
        DB::table('admin_role_menu')->truncate();

        // `order` is a PER-PARENT sequence: root sections 1..N in tree() order,
        // and each section's children 1..M in tree() order. laravel-admin sorts
        // a flat `ORDER BY order` list and then buckets it by parent_id
        // (ModelTree::buildNestedArray), so only a row's rank AMONG ITS OWN
        // SIBLINGS is ever rendered — a global counter bought nothing and made
        // the numbers impossible to read or diff. This is the exact scheme
        // resources/admin/menu-order.manifest is generated with
        // (appgo:menu-manifest), so a fresh install satisfies appgo:sync-menu-order
        // with zero corrections.
        $rootOrder = 1;
        foreach (self::tree() as $section) {
            $children = $section['children'] ?? [];
            $parentId = DB::table('admin_menu')->insertGetId([
                'parent_id' => 0,
                'order' => $rootOrder++,
                'title' => $section['title'],
                'icon' => $section['icon'],
                'uri' => $section['uri'] ?? null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $childOrder = 1;
            foreach ($children as $title => $uri) {
                DB::table('admin_menu')->insert([
                    'parent_id' => $parentId,
                    'order' => $childOrder++,
                    'title' => $title,
                    'icon' => '•',
                    'uri' => $uri,
                    'permission' => self::URI_PERMISSION[$uri] ?? null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        // the ids were handed out again: a feature's menu record (feature_panel_rows) keeps the old one and the sidebar gate (PanelMenuGate) would stop hiding
        // the row of a closed feature; each record is pointed at the row that has its uri
        if (Schema::hasTable('feature_panel_rows')) {
            \App\Features\MenuRefs::rebind(true);
        }

        $this->backfillMissingPermissions();
        $this->assertMenuIntegrity();
    }

    /**
     * Retires the 'Developer' root the way 2026_08_13_120000 did: move its
     * /dev leaf into Other, then drop the parent once it is empty. A menu
     * rebuilt from the old tree() re-created that section, so an older install
     * could still carry a 'Developer' root.
     */
    private function retireDeveloperSection(): void
    {
        $developer = DB::table('admin_menu')
            ->where('parent_id', 0)
            ->where('title', 'Developer')
            ->whereNull('uri')
            ->first();

        if (!$developer) {
            return;
        }

        DB::table('admin_menu')->where('uri', '/dev')->delete();   // the Dev Dashboard is gone

        if (DB::table('admin_menu')->where('parent_id', $developer->id)->exists()) {
            return;
        }

        DB::table('admin_role_menu')->where('menu_id', $developer->id)->delete();
        DB::table('admin_menu')->where('id', $developer->id)->delete();
    }

    /**
     * On a menu that already exists (a fresh install gets all of it from tree()):
     *  - the first Settings item reads "General Settings";
     *  - the deleted accounts are "Deleted Accounts" under Users; their restore period and the reasons are "Account Settings" under Settings: the log's own row goes;
     *  - the duplicate user editor (users-settings), the Dev Dashboard (/dev), the two who-blocked-whom screens and the notification-keys page (now a card of Third Party) go;
     *  - the menu editor (auth/menu) becomes "Menu Order" under "For Developers", all its functions kept.
     * Keyed on the exact old titles, so a name an admin changed since is left alone.
     */
    private function applyRetiredMenuRows(): void
    {
        $settings = DB::table('admin_menu')->where('title', 'Settings')->whereNull('uri')->value('id');
        if ($settings) {
            $this->notArranged(DB::table('admin_menu')->where('parent_id', $settings)->where('uri', 'settings')->where('title', 'Settings'))
                ->update(['title' => 'General Settings', 'updated_at' => now()]);
            DB::table('admin_menu')->where('parent_id', $settings)->whereIn('uri', ['account-deletion-requests'])->delete();
        }
        $this->notArranged(DB::table('admin_menu')->where('uri', 'trashed-users')->whereIn('title', ['Trashed Users', 'Account Deletion']))
            ->update(['title' => 'Deleted Accounts', 'updated_at' => now()]);

        // Screens the base no longer has (their routes are gone, so the row is a 404): the duplicate user editor, the Dev Dashboard, the two
        // who-blocked-whom screens, the notification-keys page and the old Total Statistics page. A screen a feature owns (users-settings,
        // codes) is that feature's row now: a row a feature recorded is theirs, and stays.
        $owned = Schema::hasTable('feature_panel_rows') ? DB::table('feature_panel_rows')->where('kind', 'menu')->pluck('ref_key')->all() : [];
        $gone = array_values(array_diff(['users-settings', '/dev', 'commissions', 'offers', 'notification-settings', 'blacks', 'black-lists', 'total-statistics', 'codes', 'custom-settings', 'user-devices-histories', 'notifications/grid', 'auth/permissions', 'auth/setting', 'account', 'delete-accounts', 'official_msgs'], $owned));
        $ids = DB::table('admin_menu')->whereIn('uri', $gone)->pluck('id')->all();
        if ($ids !== []) {
            DB::table('admin_role_menu')->whereIn('menu_id', $ids)->delete();
            DB::table('admin_menu')->whereIn('id', $ids)->delete();
        }

        // the staff member's own page (auth/setting) is in the user card of the header, not in the sidebar: its row, and the old 'account' one, are in $gone above


        $this->moveToSection('For Developers', ['auth/menu']);
        $this->notArranged(DB::table('admin_menu')->where('uri', 'auth/menu')->where('title', 'Menu'))
            ->update(['title' => 'Menu Order', 'updated_at' => now()]);

        $this->mergeLeftoverSections();
    }

    /**
     * On a menu that already exists: ONE developers section ("Other" is "For Developers": what is left in it moves there and
     * the empty section goes), "Bans" is a page of "Users" and the Moderation section goes when nothing else is in it (the features that put a page
     * there, the word filter, plant the section again themselves), and "Dashboard" is a
     * plain link (a section row with no pages and no uri is an empty section).
     */
    private function mergeLeftoverSections(): void
    {
        $developers = DB::table('admin_menu')->where('parent_id', 0)->where('title', 'For Developers')->whereNull('uri')->first();
        $other = DB::table('admin_menu')->where('parent_id', 0)->where('title', 'Other')->whereNull('uri')->first();
        if ($developers && $other) {
            $leftover = DB::table('admin_menu')->where('parent_id', $other->id);
            if (\App\Support\SchemaProbe::hasColumn('admin_menu', 'arranged')) {
                $leftover->where('arranged', 0); // a page the admin placed stays where he put it
            }
            $leftover->update(['parent_id' => $developers->id, 'updated_at' => now()]);
        }
        if ($other && ! DB::table('admin_menu')->where('parent_id', $other->id)->exists()) {
            DB::table('admin_role_menu')->where('menu_id', $other->id)->delete();
            DB::table('admin_menu')->where('id', $other->id)->delete();
        }

        $this->moveToSection('Users', ['bans']);
        $moderation = DB::table('admin_menu')->where('parent_id', 0)->where('title', 'Moderation')->whereNull('uri')->first();
        if ($moderation && ! DB::table('admin_menu')->where('parent_id', $moderation->id)->exists()) {
            DB::table('admin_role_menu')->where('menu_id', $moderation->id)->delete();
            DB::table('admin_menu')->where('id', $moderation->id)->delete();
        }

        $this->notArranged(DB::table('admin_menu')->where('parent_id', 0)->where('title', 'Dashboard')->whereNull('uri'))
            ->update(['uri' => '/', 'updated_at' => now()]);
    }

    /** "Admin" became "Users & Permissions"; a section the admin arranged keeps the name he gave it, even when it is the old one */
    private function renameAdminSection(): void
    {
        $this->notArranged(DB::table('admin_menu')->where('title', 'Admin')->whereNull('uri'))
            ->update(['title' => 'Users & Permissions', 'updated_at' => now()]);
    }

    /** a row the admin placed or renamed in Menu Order (arranged = 1) is his; the seeder never rewrites it */
    private function notArranged(\Illuminate\Database\Query\Builder $query): \Illuminate\Database\Query\Builder
    {
        return \App\Support\SchemaProbe::hasColumn('admin_menu', 'arranged') ? $query->where('arranged', 0) : $query;
    }

    /**
     * Sets permission on any EXISTING admin_menu row whose uri is in
     * URI_PERMISSION but whose permission is still NULL/empty (ensureSection()/the
     * tree() rebuild only set permission on INSERT, so a row that already
     * existed before this fix shipped stayed NULL forever because both paths
     * skip/no-op on an existing row). This closes that gap for any
     * already-seeded install.
     */
    private function backfillMissingPermissions(): void
    {
        foreach (self::URI_PERMISSION as $uri => $permission) {
            DB::table('admin_menu')
                ->where('uri', $uri)
                ->where(function ($q) {
                    $q->whereNull('permission')->orWhere('permission', '');
                })
                ->update(['permission' => $permission, 'updated_at' => now()]);
        }
    }

    /**
     * Fails loudly instead of silently reproducing the client incident: a menu row missing entirely, or present with
     * permission=NULL outside the documented binding-only exceptions,
     * used to pass every existing check because nothing ever compared the
     * seeded state against what tree()/URI_PERMISSION actually expect.
     */
    private function assertMenuIntegrity(): void
    {
        $missing = collect(self::URI_PERMISSION)
            ->keys()
            ->reject(fn ($uri) => DB::table('admin_menu')->where('uri', $uri)->exists())
            ->values();

        if ($missing->isNotEmpty()) {
            throw new \RuntimeException(
                'AdminMenuRebuildSeeder integrity check failed: admin_menu is missing rows for '
                . $missing->count() . ' known uri(s): ' . $missing->implode(', ')
            );
        }

        $parentIds = DB::table('admin_menu')->where('parent_id', '!=', 0)->pluck('parent_id')->unique();
        $unexpectedNullPermission = DB::table('admin_menu')
            ->where('parent_id', '!=', 0)
            ->whereNotIn('id', $parentIds)
            ->where(function ($q) {
                $q->whereNull('permission')->orWhere('permission', '');
            })
            ->whereNotIn('uri', self::INTENTIONAL_PERMISSIONLESS_URIS)
            // a row a feature planted is that feature's to guard (its feature.json gives it its permission)
            ->whereNotIn('uri', Schema::hasTable('feature_panel_rows') ? DB::table('feature_panel_rows')->where('kind', 'menu')->pluck('ref_key')->all() : [])
            ->pluck('uri');

        if ($unexpectedNullPermission->isNotEmpty()) {
            throw new \RuntimeException(
                'AdminMenuRebuildSeeder integrity check failed: '
                . $unexpectedNullPermission->count() . ' leaf menu row(s) have no permission slug '
                . '(will be invisible to any future non-super role): ' . $unexpectedNullPermission->implode(', ')
            );
        }

        // A uri appearing twice renders the same page twice in the sidebar and
        // silently defeats the deploy guard, which compares a deduped SET of
        // uri||title pairs against the manifest. A duplicate
        // leaf (one under two different sections) went uncaught by any check before this one.
        $duplicateUris = DB::table('admin_menu')
            ->whereNotNull('uri')
            ->select('uri')
            ->groupBy('uri')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('uri');

        if ($duplicateUris->isNotEmpty()) {
            throw new \RuntimeException(
                'AdminMenuRebuildSeeder integrity check failed: '
                . $duplicateUris->count() . ' uri(s) appear on more than one menu row '
                . '(duplicate sidebar entries): ' . $duplicateUris->implode(', ')
            );
        }
    }

    /**
     * Whether this install already has the sidebar of tree(): its "Users & Permissions" section (or "For Developers"), or - once the owner
     * renamed those in Menu Order - the Roles page under a section. Only an install with none of them gets the truncate-and-rebuild, so a
     * rename of a section (the owner's) never wipes the sidebar he arranged.
     */
    private function menuIsRebuilt(): bool
    {
        $section = fn (string $title) => DB::table('admin_menu')->where('title', $title)->whereNull('uri')->exists();
        if ($section('Users & Permissions') || $section('For Developers')) {
            return true;
        }

        $roles = DB::table('admin_menu')->where('uri', 'auth/roles')->where('parent_id', '>', 0)->value('parent_id');

        return $roles !== null && DB::table('admin_menu')->where('id', $roles)->where('title', '!=', 'App')->exists();
    }

    /**
     * The general rule for an install whose menu was rebuilt before a page joined tree(): every page of tree() with no row anywhere in
     * admin_menu is added, at the end of its section. The section is the one with that title, else the one its sibling pages sit in (the
     * owner renamed it), else a new one. Rows that exist are never touched, so the owner's order (arranged), his moves and his
     * hiding (a row he hid or moved is still a row, found by uri) stay as they are.
     */
    private function backfillMissingTreeRows(): void
    {
        foreach (self::tree() as $section) {
            $children = $section['children'] ?? [];
            $missing = array_filter($children, fn ($uri) => ! DB::table('admin_menu')->where('uri', $uri)->exists());
            if ($missing === []) {
                continue;
            }

            $parentId = DB::table('admin_menu')->where('title', $section['title'])->whereNull('uri')->value('id');
            if ($parentId === null) {
                $sibling = DB::table('admin_menu')->whereIn('uri', array_values($children))->where('parent_id', '>', 0)->orderBy('id')->value('parent_id');
                $parentId = $sibling ?? DB::table('admin_menu')->insertGetId([
                    'parent_id' => 0,
                    'order' => (int) DB::table('admin_menu')->where('parent_id', 0)->max('order') + 1,
                    'title' => $section['title'],
                    'icon' => $section['icon'],
                    'uri' => $section['uri'] ?? null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ] + \App\Support\MenuNewDot::planted());
            }

            $order = (int) DB::table('admin_menu')->where('parent_id', $parentId)->max('order');
            foreach ($missing as $title => $uri) {
                DB::table('admin_menu')->insert([
                    'parent_id' => $parentId,
                    'order' => ++$order,
                    'title' => $title,
                    'icon' => '•',
                    'uri' => $uri,
                    'permission' => self::URI_PERMISSION[$uri] ?? null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ] + \App\Support\MenuNewDot::planted());
            }
        }
    }

    /** @param array<string, mixed> $section */
    private function anyChildExists(array $section): bool
    {
        $uris = array_values(array_filter(array_map('strval', $section['children'] ?? [])));

        return $uris !== [] && DB::table('admin_menu')->whereIn('uri', $uris)->exists();
    }

    /**
     * Idempotently ensures a single section (parent + children) exists,
     * without touching or reordering anything else in the menu. Used both to
     * patch an already-rebuilt menu and, implicitly, is safe to re-run.
     */
    private function ensureSection(array $section): void
    {
        $parent = DB::table('admin_menu')
            ->where('title', $section['title'])
            ->whereNull('uri')
            ->first();

        if (! $parent && $this->anyChildExists($section)) {
            // the owner renamed the section (or moved its pages): the pages are where he put them, not a second section
            return;
        }

        if ($parent) {
            $parentId = $parent->id;
        } else {
            // Append after the last ROOT section. Scoped: `order` is a
            // per-parent sequence, so an unscoped max() would hand a new
            // section a child's number and drop it mid-sidebar.
            $maxOrder = (int) DB::table('admin_menu')->where('parent_id', 0)->max('order');
            $parentId = DB::table('admin_menu')->insertGetId([
                'parent_id' => 0,
                'order' => $maxOrder + 1,
                'title' => $section['title'],
                'icon' => $section['icon'],
                'uri' => $section['uri'] ?? null,
                'created_at' => now(),
                'updated_at' => now(),
            ] + \App\Support\MenuNewDot::planted());
        }

        $maxChildOrder = (int) DB::table('admin_menu')->where('parent_id', $parentId)->max('order');
        foreach ($section['children'] ?? [] as $title => $uri) {
            // a page the owner moved to another section is still that page
            $exists = DB::table('admin_menu')->where('uri', $uri)->exists();
            if ($exists) {
                continue;
            }
            $maxChildOrder++;
            DB::table('admin_menu')->insert([
                'parent_id' => $parentId,
                'order' => $maxChildOrder,
                'title' => $title,
                'icon' => '•',
                'uri' => $uri,
                'permission' => self::URI_PERMISSION[$uri] ?? null,
                'created_at' => now(),
                'updated_at' => now(),
            ] + \App\Support\MenuNewDot::planted());
        }
    }

    /**
     * Re-parents existing menu rows (found by uri, wherever they currently
     * sit) into the named section, keeping their titles. Rows already in the
     * section (or missing entirely) are left untouched. Idempotent.
     */
    private function moveToSection(string $sectionTitle, array $uris): void
    {
        $parent = DB::table('admin_menu')
            ->where('title', $sectionTitle)
            ->whereNull('uri')
            ->first();

        if (!$parent) {
            return;
        }

        foreach ($uris as $uri) {
            $rows = DB::table('admin_menu')->where('uri', $uri)->orderBy('id')->get();
            if ($rows->isEmpty()) {
                continue;
            }
            // a row the owner placed in Menu Order stays where he put it
            if ($rows->contains(fn ($row) => ! empty($row->arranged ?? 0))) {
                continue;
            }
            // Keep a single row for this uri: prefer one already under the
            // target (covers the case where ensureSection() inserted a fresh
            // child there before the old row was moved), drop the rest.
            $keep = $rows->firstWhere('parent_id', $parent->id) ?? $rows->first();
            DB::table('admin_menu')
                ->where('uri', $uri)
                ->where('id', '!=', $keep->id)
                ->delete();
            if ($keep->parent_id != $parent->id) {
                DB::table('admin_menu')
                    ->where('id', $keep->id)
                    ->update([
                        'parent_id' => $parent->id,
                        'order' => (int) DB::table('admin_menu')
                            ->where('parent_id', $parent->id)->max('order') + 1,
                        'updated_at' => now(),
                    ]);
            }
        }
    }

    /**
     * Removes specific child URIs from a named section (used when items move
     * to their own section — e.g. the ad pages out of Content). Idempotent.
     */
    private function removeFromSection(string $sectionTitle, array $uris): void
    {
        $parent = DB::table('admin_menu')
            ->where('title', $sectionTitle)
            ->whereNull('uri')
            ->first();

        if (!$parent) {
            return;
        }

        DB::table('admin_menu')
            ->where('parent_id', $parent->id)
            ->whereIn('uri', $uris)
            ->delete();
    }




    /**
     * Notifications section: notification admin lives in ONE
     * section beside Settings — the templates page (moved out of Content) plus
     * the aggregated notification settings screen. Kept as its own method so it
     * can be added to an already-rebuilt menu via ensureSection().
     */
    public static function notificationsSection(): array
    {
        return ['title' => 'Notifications', 'icon' => 'fa-bell', 'children' => [
            'Notification Templates' => 'notification-templates',
        ]];
    }

    /**
     * What only a developer touches. The menu editor stays as "Menu Order" with all its functions (add/edit/delete/reorder), only renamed and moved here, beside the
     * queue monitor; the Dev Dashboard is gone.
     */
    public static function developerSection(): array
    {
        return ['title' => 'For Developers', 'icon' => 'fa-code', 'children' => [
            'Menu Order' => 'auth/menu',
            'Task Queue' => '/queue-monitor',
            // Every piece of the dashboard kit, drawn live (platform admin only, like the task queue)
            'Kit Library (Dashboard Elements)' => 'kit-library',
            // the switch that shows the kit library row in the app's Me page
            'App Kit Library' => 'app-kit-library',
        ]];
    }

    /**
     * Section => children (title => uri), the base's own sections only: a feature plants its section or its rows when it is installed
     * (slots.panel_menu of its feature.json). URIs verified against app/Admin/routes.php.
     */
    public static function tree(): array
    {
        return [
            ['title' => 'Dashboard', 'icon' => 'fa-bar-chart', 'uri' => '/'],

            ['title' => 'Users', 'icon' => 'fa-users', 'children' => [
                'Users' => 'users',
                'User Statistics' => 'user-statistics',
                // the deleted accounts, with restore (the restore period and the reasons are Settings > Account Settings)
                'Deleted Accounts' => 'trashed-users',
                'Bans' => 'bans',
            ]],

            self::notificationsSection(),

            // Renamed from "Admin". The standalone Permissions
            // page is gone (permissions are managed inside the role form);
            // Menu is parked in Other; Operation Log stays.
            ['title' => 'Users & Permissions', 'icon' => 'fa-shield', 'children' => [
                'Admin Users' => 'auth/users',
                'Roles' => 'auth/roles',
                'Operation Log' => 'auth/logs',
            ]],

            // Settings second to last, the developers' section last in the sidebar.
            ['title' => 'Settings', 'icon' => 'fa-cogs', 'children' => [
                // The first item of the Settings section reads "General Settings"
                'General Settings' => 'settings',
                // Single white-label source for all third-party credentials
                // (Firebase / payments / SMS / stream). Route lives at
                // app/Admin/routes.php (SettingController@thirdParty). A fresh
                // install must carry it so the operator can wire the client's
                // own keys without a manual migration.
                'Third Party Settings' => 'third-party-settings',
                'Languages' => 'languages',
                // The fixed public pages (about, privacy, terms, child-safety, delete-account) live here
                'Pages' => 'pages',
                'App Features' => 'app-features',
                'Default Screen Settings' => 'default-app-screen-settings',
                // the restore period of a deleted account and the reasons a person can pick when deleting
                'Account Settings' => 'account-settings',
            ]],

            self::developerSection(),

        ];
    }

}
