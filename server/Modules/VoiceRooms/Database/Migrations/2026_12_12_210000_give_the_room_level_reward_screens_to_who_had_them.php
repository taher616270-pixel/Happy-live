<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The screens of the room level rewards (the intervals, their rewards, who won them) are the rooms', under the rooms'
 * own keys (slots.panel_permissions). Nobody who had them in the levels is shut out: every role and every account holding a levels key
 * of these screens gets the rooms' key of the same screen and verb. The levels' keys, their grants and every levels table stay as they are.
 *
 * A rooms key that is not there yet (a feature upgrade runs the migrations before it plants the panel rows) is made here with the
 * category and the name the installer would give it, and no type: the installer then takes it over as the rooms' own and gives it its types.
 * Safe to run any number of times: a grant that is there is not given twice.
 */
return new class extends Migration
{
    /** the levels' key => the rooms' key of the same screen and verb */
    private const KEYS = [
        'browse-level-interval' => 'voice_rooms.browse-level-intervals',
        'show-level-interval' => 'voice_rooms.show-level-intervals',
        'create-level-interval' => 'voice_rooms.create-level-intervals',
        'edit-level-interval' => 'voice_rooms.edit-level-intervals',
        'delete-level-interval' => 'voice_rooms.delete-level-intervals',
        'browse-reward-level-interval' => 'voice_rooms.browse-level-rewards',
        'show-reward-level-interval' => 'voice_rooms.show-level-rewards',
        'create-reward-level-interval' => 'voice_rooms.create-level-rewards',
        'edit-reward-level-interval' => 'voice_rooms.edit-level-rewards',
        'delete-reward-level-interval' => 'voice_rooms.delete-level-rewards',
        'browse-room-level-history' => 'voice_rooms.browse-level-winners',
    ];

    /** the grant tables: table => the column of the holder */
    private const GRANTS = [
        'admin_role_permissions' => 'role_id',
        'admin_user_permissions' => 'user_id',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('admin_permissions')) {
            return;
        }

        $old = DB::table('admin_permissions')->whereIn('slug', array_keys(self::KEYS))->pluck('id', 'slug')->all();
        $given = false;
        foreach (self::KEYS as $oldKey => $newKey) {
            if (! isset($old[$oldKey])) {
                continue;
            }
            foreach (self::GRANTS as $table => $holder) {
                if (! Schema::hasTable($table)) {
                    continue;
                }
                $holders = DB::table($table)->where('permission_id', $old[$oldKey])->distinct()->pluck($holder)->all();
                if ($holders === []) {
                    continue;
                }
                $newId = $this->permission($newKey);
                $has = DB::table($table)->where('permission_id', $newId)->whereIn($holder, $holders)->pluck($holder)->all();
                foreach (array_diff($holders, $has) as $id) {
                    DB::table($table)->insert([$holder => $id, 'permission_id' => $newId, 'created_at' => now(), 'updated_at' => now()]);
                    $given = true;
                }
            }
        }

        if ($given && method_exists(\App\Models\Admin::class, 'flushAllCachedPermissions')) {
            \App\Models\Admin::flushAllCachedPermissions();
        }
    }

    /** the id of the rooms' key, made the way PanelSlotsApplier makes it when it is not there yet */
    private function permission(string $key): int
    {
        $id = DB::table('admin_permissions')->where('slug', $key)->value('id');
        if ($id !== null) {
            return (int) $id;
        }

        $name = ucfirst(str_replace(['-', '.', '_'], ' ', $key));
        $row = [
            // admin_permissions.name is unique too: the key itself when the name is taken
            'name' => DB::table('admin_permissions')->where('name', $name)->exists() ? $key : $name,
            'slug' => $key,
            'created_at' => now(),
            'updated_at' => now(),
        ];
        if (Schema::hasColumn('admin_permissions', 'category')) {
            $row['category'] = 'Room';
        }

        return (int) DB::table('admin_permissions')->insertGetId($row);
    }

    /** The grants are the admins' from now on; nothing is taken back. */
    public function down(): void
    {
    }
};
