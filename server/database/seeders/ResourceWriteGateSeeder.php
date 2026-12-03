<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Canonical declaration of the permission gates that EnforceResourcePermission
 * newly enforces.
 *
 * WHY THIS IS A SHARED SOURCE AND NOT A COPY IN TWO FILES
 * ------------------------------------------------------
 * PermissionTypeSeeder's prune used to hard-delete every
 * admin_permissions row the seeder did not declare, pivot rows included, so a
 * migration planting these slugs without the seeder knowing them was wiped on
 * the next deploy. The prune now deletes only RETIRED_SLUGS; one list here is
 * still what keeps the migration and the seeder from drifting.
 *
 * Both callers therefore read THIS array and nothing else:
 *   - PermissionTypeSeeder::run() calls plant() on every deploy;
 *   - the 2026_09_02 migration calls plant() to create the rows on instances
 *     that are already live and will not be seeded from scratch.
 *
 * WHAT IS AND IS NOT IN HERE
 * --------------------------
 * Only gates whose controller actually has a form() - a real write surface an
 * operator uses today and would lose to a 403. Deliberately absent:
 *
 *  - the 28 "dead" pages (72 slugs) whose controllers have no form() anywhere:
 *    their store/update/destroy already fatal today, because HasResourceActions
 *    calls $this->form(). Gating them turns a 500 into a 403, which is a strict
 *    improvement, and seeding them would put 72 rights for screens that do not
 *    exist on the role editor in front of the customer.
 *  - the "already checked" set (43 pages / 73 slugs) whose controllers ALREADY check a slug
 *    that has no row, so they are 403 today with or without the guard. That is
 *    a pre-existing defect, not part of this change.
 *
 * TYPES
 * -----
 * Types are derived from the portals each set of routes actually serves, never
 * assumed. A slug registered only under 'admin' does not render on another
 * portal's role screen, so the guard would refuse an operator who cannot be
 * granted the right - strictly worse than the hole it closes. The types of the
 * other portals are added by the features that serve them (FeatureRegistrations::writeGate:
 * the same page from a feature adds its verbs and types to the base's entry). Every category
 * below is already declared for the types it is paired with in
 * PermissionTypeSeeder; a page a feature registers (FeatureRegistrations::writeGate) may name a category the base does not declare
 * (Milestone, reward), so plant() gives that category its role screen tab when the tab is missing.
 */
class ResourceWriteGateSeeder extends Seeder
{
    /** page key => [category (a PermissionTypeSeeder category name), verbs, permission types] */
    public const GATES = [
        // ---- Gates the guard newly enforces on a live write surface.
        //      Types are route-derived: a slug registered only under 'admin'
        //      never renders on another portal's role screen, so the guard
        //      would refuse an operator who cannot be granted the right.
        'deleted-accounts'                => ['users', ['create', 'delete', 'edit'], ['admin']],
        'users-devices'                   => ['users', ['create', 'delete', 'edit'], ['admin']],

        // ---- Gates of the controllers that ALREADY check but that
        //      never had a row, so these screens answer 403 today, guard or no
        //      guard. Only the ones behind a real form() are here - the other
        //      39 slugs sit on routes with no form() at all, which fatal on
        //      write regardless, and seeding rights for screens that do not
        //      exist would only clutter the role editor.
    ];

    /**
     * Every slug this class owns, flat.
     *
     * @return string[]
     */
    public static function slugs(): array
    {
        $slugs = [];

        foreach (self::gates() as $key => [$category, $verbs, $types]) {
            foreach ($verbs as $verb) {
                $slugs[] = "{$verb}-{$key}";
            }
        }

        return $slugs;
    }

    /**
     * Insert every missing row and its permission_types pivots. Idempotent.
     *
     * @return string[] the declared slugs
     */
    public static function plant(): array
    {
        foreach (self::gates() as $key => [$category, $verbs, $types]) {
            foreach ($verbs as $verb) {
                $slug = "{$verb}-{$key}";

                DB::table('admin_permissions')->updateOrInsert(
                    ['slug' => $slug],
                    [
                        // Same display-name convention as PermissionTypeSeeder.
                        'name'       => ucfirst($verb) . ' ' . str_replace('-', ' ', $key),
                        'category'   => $category,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]
                );

                $permissionId = DB::table('admin_permissions')->where('slug', $slug)->value('id');

                foreach ($types as $type) {
                    DB::table('permission_types')->updateOrInsert(
                        ['permission_id' => $permissionId, 'type' => $type],
                        ['created_at' => now(), 'updated_at' => now()]
                    );
                    self::ensureRoleCategory($category, $type);
                }
            }
        }

        return self::slugs();
    }

    /** the role screen's tab of a category for a type, inserted only when it is not there (an existing tab keeps its name and its place) */
    private static function ensureRoleCategory(string $category, string $type): void
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('role_categories')
            || DB::table('role_categories')->where(['slug' => $category, 'type' => $type])->exists()) {
            return;
        }
        DB::table('role_categories')->insert([
            'slug' => $category,
            'type' => $type,
            'name_en' => $category,
            'sort' => (int) DB::table('role_categories')->where('type', $type)->max('sort') + 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function run(): void
    {
        self::plant();
    }

    /** the base's pages plus the pages the installed features registered (FeatureRegistrations::writeGate) */
    public static function gates(): array
    {
        $gates = self::GATES;
        foreach (\App\Support\FeatureRegistrations::writeGates() as $page => [$category, $verbs, $types]) {
            if (isset($gates[$page])) {
                $gates[$page][1] = array_values(array_unique(array_merge($gates[$page][1], $verbs)));
                $gates[$page][2] = array_values(array_unique(array_merge($gates[$page][2], $types)));

                continue;
            }
            $gates[$page] = [$category, $verbs, $types];
        }

        return $gates;
    }
}
