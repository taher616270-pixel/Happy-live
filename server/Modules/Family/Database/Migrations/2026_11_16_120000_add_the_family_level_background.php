<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A family level gets a background picture (the colour the level sits on: level 1 purple, ...), drawn under the family's card in the small profile sheet.
 *   1. every level row is copied whole (id, name, img, exp, members, admins) to f_families__levels_backup_20261116 BEFORE anything changes (rows already there are left as they are);
 *   2. the column `bg_img` (the picture's path, like `img`) is added when it is not there.
 * Nothing is dropped or rewritten, and it is safe to run any number of times.
 */
return new class extends Migration
{
    private const BACKUP = 'f_families__levels_backup_20261116';

    public function up(): void
    {
        if (! Schema::hasTable('family_levels')) {
            return;
        }

        $this->backup();

        if (! Schema::hasColumn('family_levels', 'bg_img')) {
            Schema::table('family_levels', function (Blueprint $table) {
                $table->string('bg_img')->nullable()->after('img');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('family_levels') && Schema::hasColumn('family_levels', 'bg_img')) {
            Schema::table('family_levels', function (Blueprint $table) {
                $table->dropColumn('bg_img');
            });
        }
    }

    private function backup(): void
    {
        if (! Schema::hasTable(self::BACKUP)) {
            Schema::create(self::BACKUP, function (Blueprint $table) {
                $table->unsignedBigInteger('id')->primary();
                $table->string('name')->nullable();
                $table->string('img')->nullable();
                $table->unsignedBigInteger('exp')->nullable();
                $table->unsignedBigInteger('members')->nullable();
                $table->unsignedBigInteger('admins')->nullable();
            });
        }

        $columns = array_values(array_filter(
            ['id', 'name', 'img', 'exp', 'members', 'admins'],
            fn (string $column) => Schema::hasColumn('family_levels', $column)
        ));

        $rows = DB::table('family_levels')->select($columns)->whereNotIn('id', DB::table(self::BACKUP)->select('id'));
        DB::table(self::BACKUP)->insertUsing($columns, $rows);
    }
};
