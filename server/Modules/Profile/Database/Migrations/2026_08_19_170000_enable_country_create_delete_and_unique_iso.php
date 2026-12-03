<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner request 2026-08-19: the countries page (admin/countries) gains
 * create + delete, with `countries` as the single source of truth.
 *
 * 1. Seeds the two new permission gates (create-country / delete-country)
 *    the same way 2026_08_16_130000 seeded its rows (insert-if-missing,
 *    'admin' permission-type pivot, granted to pm). PermissionTypeSeeder
 *    was updated in the same commit — keep both in sync.
 *
 * 2. Adds UNIQUE indexes on countries.iso and countries.iso3 (2026-08-19
 *    audit recommendation): the form now enforces uniqueness, but without
 *    a DB constraint concurrent writes could still slip a duplicate in.
 *    Duplicate cleanup first, idempotent:
 *      - blank strings are normalized to NULL (MySQL allows many NULLs in
 *        a unique index, and '' duplicates are legacy noise, not data);
 *      - among real duplicates the row that is IN USE (users linked) or
 *        oldest wins; the loser's iso/iso3 is nulled — the row itself is
 *        never deleted (it may carry FKs).
 */
return new class extends Migration
{
    /**
     * Every table up() and down() touch, checked as ONE set.
     *
     * A guard over part of the write set is the bug it looks like a fix for:
     * 2026_08_16_130000 checked admin_permissions, wrote permission_types too,
     * and died half-applied where the second table was absent -- the gate row
     * landed, its type row did not (measured 2026-09-15). What this migration
     * cannot finish in full it must not start. A no-op wherever all of these
     * exist, which is every production database.
     *
     * @var string[]
     */
    private const GUARDED_TABLES = [
        'admin_permissions',
        'permission_types',
        'admin_role_permissions',
        'admin_roles',
        'countries',
        'users',
    ];

    public function up(): void
    {
        if (! $this->tablesReady()) {
            return;
        }

        $this->seedPermissions();
        $this->addUniqueIndexes();
    }

    public function down(): void
    {
        if (! $this->tablesReady()) {
            return;
        }

        Schema::table('countries', function ($table) {
            if ($this->indexExists('countries', 'countries_iso_unique')) {
                $table->dropUnique('countries_iso_unique');
            }
            if ($this->indexExists('countries', 'countries_iso3_unique')) {
                $table->dropUnique('countries_iso3_unique');
            }
        });

        if (Schema::hasTable('admin_permissions')) {
            $ids = DB::table('admin_permissions')
                ->whereIn('slug', ['create-country', 'delete-country'])
                ->pluck('id');

            DB::table('admin_role_permissions')->whereIn('permission_id', $ids)->delete();
            DB::table('permission_types')->whereIn('permission_id', $ids)->delete();
            DB::table('admin_permissions')->whereIn('id', $ids)->delete();

            $this->flushAdminPermissionCaches();
        }
    }

    private function seedPermissions(): void
    {
        if (!Schema::hasTable('admin_permissions')) {
            return;
        }

        $category = DB::table('admin_permissions')
            ->where('slug', 'browse-country')
            ->value('category') ?: 'general';

        $inserted = [];

        foreach (['create', 'delete'] as $verb) {
            $slug = "{$verb}-country";

            if (DB::table('admin_permissions')->where('slug', $slug)->exists()) {
                continue;
            }

            $id = DB::table('admin_permissions')->insertGetId([
                'name'       => ucfirst($verb) . ' country',
                'slug'       => $slug,
                'category'   => $category,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('permission_types')->updateOrInsert(
                ['permission_id' => $id, 'type' => 'admin'],
                ['created_at' => now(), 'updated_at' => now()]
            );

            $inserted[] = $id;
        }

        if ($inserted === []) {
            return;
        }

        $pmRoleId = DB::table('admin_roles')->where('slug', 'pm')->value('id');
        if ($pmRoleId) {
            foreach ($inserted as $pid) {
                DB::table('admin_role_permissions')->updateOrInsert(
                    ['role_id' => $pmRoleId, 'permission_id' => $pid],
                    ['created_at' => now(), 'updated_at' => now()]
                );
            }
        }

        $this->flushAdminPermissionCaches();
    }

    private function addUniqueIndexes(): void
    {
        foreach (['iso', 'iso3'] as $column) {
            $indexName = "countries_{$column}_unique";

            if ($this->indexExists('countries', $indexName)) {
                continue;
            }

            // '' -> NULL so blanks don't collide inside the unique index.
            DB::table('countries')->where($column, '')->update([$column => null]);

            $this->resolveDuplicates($column);

            Schema::table('countries', function ($table) use ($column, $indexName) {
                $table->unique($column, $indexName);
            });
        }
    }

    /**
     * For each duplicated value keep the row with linked users (most users,
     * then oldest id) and NULL the column on the rest. Rows are never
     * deleted here — they may be referenced by FKs.
     */
    private function resolveDuplicates(string $column): void
    {
        $duplicates = DB::table('countries')
            ->select($column)
            ->whereNotNull($column)
            ->groupBy($column)
            ->havingRaw('COUNT(*) > 1')
            ->pluck($column);

        foreach ($duplicates as $value) {
            $keeperId = DB::table('countries as c')
                ->leftJoin('users as u', 'u.country_id', '=', 'c.id')
                ->where("c.{$column}", $value)
                ->groupBy('c.id')
                ->orderByRaw('COUNT(u.id) DESC')
                ->orderBy('c.id')
                ->value('c.id');

            DB::table('countries')
                ->where($column, $value)
                ->where('id', '!=', $keeperId)
                ->update([$column => null, 'updated_at' => now()]);
        }
    }

    private function indexExists(string $table, string $indexName): bool
    {
        $indexes = DB::select("SHOW INDEX FROM `{$table}` WHERE Key_name = ?", [$indexName]);

        return count($indexes) > 0;
    }

    private function tablesReady(): bool
    {
        foreach (self::GUARDED_TABLES as $table) {
            if (! Schema::hasTable($table)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Inlined from App\Traits\AdminTraits\HasPermissions::
     * flushAllCachedPermissions() so this migration has no App\ dependency —
     * a migrate-first deploy ships migrations before the code
     * that defines that trait arrives. Same three cache operations, same
     * afterCommit timing.
     */
    private function flushAdminPermissionCaches(): void
    {
        DB::afterCommit(function () {
            Cache::add('admin_perm_cache_version', 1);
            Cache::increment('admin_perm_cache_version');
            Cache::forget('rbac_super_role_ids');
        });
    }
};
