<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Live is a feature of its own, so its panel pages sit in a section of their own ("Live Broadcast"), no longer inside "Rooms & Live" with the
 * rooms. A new install plants the section from slots.panel_menu; this moves the two rows a server that is already installed has, found by uri
 * (live-rooms, live-reports), into it:
 *   1. the rows that sit under the old section "Rooms & Live" (and only those) are copied whole to admin_menu_backup_live_20261110;
 *   2. the section "Live Broadcast" is found (a top row with that title and no uri) or planted right after the old one, and recorded
 *      for the Live feature (feature_panel_rows) when planted here;
 *   3. each of those rows takes it as its parent;
 *   4. the old section, when it has no row left under it (the rooms moved out of it too, or never were there), is copied to the same backup
 *      (and its role grants to admin_role_menu_backup_live_20261110) and removed. One that still holds a row (a custom one an admin made, or
 *      the rooms') stays, so whichever migration runs last (this one or the rooms') is the one that removes it.
 * Nothing else is deleted or renamed: permissions and the role grants of the moved rows stay. Safe to run any number of times, and on a server
 * that has no Live rows. It uses no application code.
 */
return new class extends Migration {
    private const SLUG = 'live';

    private const SECTION = 'Live Broadcast';

    private const LEAVES = ['live-rooms', 'live-reports'];

    private const OLD_SECTION = 'Rooms & Live';

    private const BACKUP = 'admin_menu_backup_live_20261110';

    private const BACKUP_GRANTS = 'admin_role_menu_backup_live_20261110';

    public function up(): void
    {
        if (! Schema::hasTable('admin_menu')) {
            return;
        }

        $oldIds = DB::table('admin_menu')->where('parent_id', 0)->where('title', self::OLD_SECTION)->whereNull('uri')->pluck('id')->map(fn ($v) => (int) $v)->all();
        $rows = $oldIds === [] ? collect() : DB::table('admin_menu')->whereIn('uri', self::LEAVES)->whereIn('parent_id', $oldIds)->get();
        if ($rows->isEmpty()) {
            $this->removeEmptyOldSections($oldIds);

            return;
        }

        $this->backup($rows->pluck('id')->all());

        DB::transaction(function () use ($rows): void {
            $section = DB::table('admin_menu')->where('parent_id', 0)->where('title', self::SECTION)->whereNull('uri')->first();
            if ($section === null) {
                $section = $this->plant($rows->first());
            }
            $sectionId = (int) $section->id;

            foreach ($rows as $row) {
                DB::table('admin_menu')->where('id', $row->id)->update([
                    'parent_id' => $sectionId,
                    'order' => (int) DB::table('admin_menu')->where('parent_id', $sectionId)->max('order') + 1,
                    'updated_at' => now(),
                ]);
            }
        });

        $this->removeEmptyOldSections($oldIds);
    }

    public function down(): void
    {
        // nothing: the rows stay where the owner now finds them; the copy before the move is in the backup table
    }

    private function backup(array $ids): void
    {
        if (! Schema::hasTable(self::BACKUP)) {
            Schema::create(self::BACKUP, function (Blueprint $table) {
                $table->unsignedBigInteger('id')->primary();
                $table->unsignedBigInteger('parent_id')->default(0);
                $table->integer('order')->default(0);
                $table->string('title', 50)->nullable();
                $table->string('icon', 50)->nullable();
                $table->string('uri', 255)->nullable();
                $table->string('permission', 255)->nullable();
            });
        }

        $query = DB::table('admin_menu')->select(['id', 'parent_id', 'order', 'title', 'icon', 'uri', 'permission'])
            ->whereIn('id', $ids)
            ->whereNotIn('id', DB::table(self::BACKUP)->select('id'));

        DB::table(self::BACKUP)->insertUsing(['id', 'parent_id', 'order', 'title', 'icon', 'uri', 'permission'], $query);
    }

    /** An old section with no row left under it is copied to the backup and removed; one that still holds a row stays. */
    private function removeEmptyOldSections(array $oldIds): void
    {
        foreach ($oldIds as $id) {
            if (DB::table('admin_menu')->where('parent_id', $id)->exists() || ! DB::table('admin_menu')->where('id', $id)->exists()) {
                continue;
            }

            $this->backup([$id]);
            if (Schema::hasTable('admin_role_menu')) {
                $this->backupGrants($id);
                DB::table('admin_role_menu')->where('menu_id', $id)->delete();
            }
            DB::table('admin_menu')->where('id', $id)->delete();
        }
    }

    private function backupGrants(int $menuId): void
    {
        if (! Schema::hasTable(self::BACKUP_GRANTS)) {
            Schema::create(self::BACKUP_GRANTS, function (Blueprint $table) {
                $table->unsignedBigInteger('role_id');
                $table->unsignedBigInteger('menu_id');
                $table->primary(['role_id', 'menu_id']);
            });
        }

        $query = DB::table('admin_role_menu')->select(['role_id', 'menu_id'])->where('menu_id', $menuId)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from(self::BACKUP_GRANTS . ' as b')->whereColumn('b.role_id', 'admin_role_menu.role_id')->whereColumn('b.menu_id', 'admin_role_menu.menu_id'));

        DB::table(self::BACKUP_GRANTS)->insertUsing(['role_id', 'menu_id'], $query);
    }

    /** The section goes right after the one the first row sits in (or last), and is recorded as the Live feature's own. */
    private function plant(object $firstRow): object
    {
        $old = DB::table('admin_menu')->where('id', $firstRow->parent_id)->where('parent_id', 0)->first();
        $order = (int) DB::table('admin_menu')->where('parent_id', 0)->max('order') + 1;
        if ($old !== null) {
            $order = (int) $old->order + 1;
            DB::table('admin_menu')->where('parent_id', 0)->where('order', '>=', $order)->increment('order');
        }

        $id = (int) DB::table('admin_menu')->insertGetId([
            'parent_id' => 0,
            'order' => $order,
            'title' => self::SECTION,
            'icon' => 'fa-video-camera',
            'uri' => null,
            'permission' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if (Schema::hasTable('feature_panel_rows')) {
            DB::table('feature_panel_rows')->updateOrInsert(
                ['feature_slug' => self::SLUG, 'kind' => 'menu', 'ref_key' => 'section:' . self::SECTION],
                ['ref_id' => $id, 'created_at' => now()],
            );
        }

        return DB::table('admin_menu')->where('id', $id)->first();
    }
};
