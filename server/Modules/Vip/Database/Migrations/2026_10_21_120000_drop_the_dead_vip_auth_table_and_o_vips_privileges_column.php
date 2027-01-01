<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Clean separation 2026-10-21 (owner: "any dead table is dropped, any dead column too, with a backup").
 *
 * Dead in the VIP feature, proved by grep over the server, the panel and the app:
 *  - `vip_auth`: only a panel CRUD screen (VipAuthController, uri vip_prev) wrote to it; nothing in the server or the app reads a
 *    row. The screen, its entity and the base menu row that pointed at it ("vip privileges", uri vip_prev; the real privileges
 *    screen is vip_privilege) go with it. The privilege <-> level pivot is `vip_prev` the TABLE: it is live and stays.
 *  - `o_vips.privileges`: a string column nothing writes or reads (the level's privileges are the `vip_prev` pivot, read through
 *    the `privilegs` relation).
 *
 * A table or column that holds rows first goes whole into `<name>_backup_20261021` (a table that already exists is never
 * overwritten, so a second run changes nothing). If the backup cannot be written the object is NOT dropped.
 * down() puts the structure back (the rows stay in the backup tables).
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->dropVipAuth();
        $this->dropOVipsPrivileges();
        $this->dropTheMenuRow();
    }

    public function down(): void
    {
        if (! Schema::hasTable('vip_auth')) {
            Schema::create('vip_auth', function ($table) {
                $table->increments('id');
                $table->tinyInteger('type')->nullable();
                $table->integer('level')->nullable();
                $table->tinyInteger('enable')->nullable();
                $table->string('name')->nullable();
                $table->string('title')->nullable();
                $table->string('img_0')->nullable();
                $table->string('img_1')->nullable();
                $table->timestamps();
            });
        }
        if (Schema::hasTable('o_vips') && ! Schema::hasColumn('o_vips', 'privileges')) {
            Schema::table('o_vips', function ($table) {
                $table->string('privileges')->nullable();
            });
        }
    }

    private function dropVipAuth(): void
    {
        if (! Schema::hasTable('vip_auth')) {
            return;
        }

        if (DB::table('vip_auth')->exists()) {
            if (! Schema::hasTable('vip_auth_backup_20261021')) {
                DB::statement('CREATE TABLE `vip_auth_backup_20261021` LIKE `vip_auth`');
                DB::statement('INSERT INTO `vip_auth_backup_20261021` SELECT * FROM `vip_auth`');
            }
            if (DB::table('vip_auth_backup_20261021')->count() < DB::table('vip_auth')->count()) {
                return;
            }
        }

        Schema::drop('vip_auth');
    }

    private function dropOVipsPrivileges(): void
    {
        if (! Schema::hasTable('o_vips') || ! Schema::hasColumn('o_vips', 'privileges')) {
            return;
        }

        $held = DB::table('o_vips')->whereNotNull('privileges')->where('privileges', '!=', '')->count();
        if ($held > 0) {
            if (! Schema::hasTable('o_vips_privileges_backup_20261021')) {
                DB::statement('CREATE TABLE `o_vips_privileges_backup_20261021` (`id` BIGINT UNSIGNED NOT NULL PRIMARY KEY, `privileges` VARCHAR(255) NULL)');
                DB::statement("INSERT INTO `o_vips_privileges_backup_20261021` (`id`, `privileges`) SELECT `id`, `privileges` FROM `o_vips` WHERE `privileges` IS NOT NULL AND `privileges` != ''");
            }
            if (DB::table('o_vips_privileges_backup_20261021')->count() < $held) {
                return;
            }
        }

        Schema::table('o_vips', function ($table) {
            $table->dropColumn('privileges');
        });
    }

    private function dropTheMenuRow(): void
    {
        if (! Schema::hasTable('admin_menu')) {
            return;
        }

        $ids = DB::table('admin_menu')->where('uri', 'vip_prev')->pluck('id');
        if ($ids->isEmpty()) {
            return;
        }

        if (Schema::hasTable('admin_role_menu')) {
            DB::table('admin_role_menu')->whereIn('menu_id', $ids)->delete();
        }
        DB::table('admin_menu')->whereIn('id', $ids)->delete();
    }
};
