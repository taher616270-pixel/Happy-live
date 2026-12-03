<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class AddDescriptionToMomentTable extends Migration
{
    /**
     * Run the migrations.
     *
     * #208: `$table->text(...)->default('')->change()` routes through
     * Doctrine DBAL, which compiles the same literal `DEFAULT ''` MySQL 8
     * rejects on BLOB/TEXT/GEOMETRY/JSON columns — the same failure class as
     * 2023_11_15_111535_add_microphone_admin_sites_column_in_rooms (measured
     * on 8.0.46, migrate:fresh from scratch, #353's isolated test
     * environment). Every existing client that already ran this migration
     * has `description` as TEXT NOT NULL DEFAULT '' (utf8mb4_unicode_ci,
     * confirmed against a migrated local DB) and this must reach the
     * identical end state on a fresh MySQL 8 install, so the fix is the raw
     * ALTER with the (expr) default syntax MySQL 8.0.13+ accepts for these
     * types, not a change in structure.
     *
     * @return void
     */
    public function up()
    {
        if (! $this->descriptionIsAlreadyText()) {
            DB::statement("ALTER TABLE `moment` MODIFY COLUMN `description` TEXT NOT NULL DEFAULT ('')");
        }
    }

    private function descriptionIsAlreadyText(): bool
    {
        $column = DB::selectOne(
            'SELECT DATA_TYPE FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            ['moment', 'description']
        );

        return $column !== null && $column->DATA_TYPE === 'text';
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('moment', function (Blueprint $table) {
            $table->string('description')->change();
        });
    }
}
