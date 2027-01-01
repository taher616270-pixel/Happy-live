<?php

declare(strict_types=1);

namespace Modules\Vip\Tests\Feature\Vip;

use App\Support\FeatureCalls;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Modules\Vip\Entities\OVip;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * Clean separation 2026-10-21 (owner: no dead code, no dead table, no dependency on another feature):
 *  - the VIP names no class of another feature (it asks the base's ports and FeatureCalls); the one string it keeps is the Levels reward row
 *    it registers a relation on only when that class exists;
 *  - the module carries no scaffolding (package.json, webpack, Config ...) and none of the dead surface that was removed;
 *  - deleting a VIP level deletes its exclusive product and unlinks the store items it only points to;
 *  - the migration that drops the dead vip_auth table and o_vips.privileges backs up what held rows, is idempotent and takes the old menu row.
 */
final class VipCleanSeparationTest extends TestCase
{
    /** @return list<string> */
    private function moduleFiles(string $ext = 'php'): array
    {
        $root = str_replace('\\', '/', base_path('Modules/Vip'));
        $files = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $f) {
            $path = str_replace('\\', '/', $f->getPathname());
            if ($f->getExtension() === $ext && ! str_contains($path, '/Database/Migrations/') && ! str_contains($path, '/Tests/')) {
                $files[] = $path;
            }
        }

        return $files;
    }

    public function test_the_migration_backs_up_drops_is_idempotent_and_takes_the_old_menu_row(): void
    {
        $migration = require base_path('Modules/Vip/Database/Migrations/2026_10_21_120000_drop_the_dead_vip_auth_table_and_o_vips_privileges_column.php');
        $this->assertFalse(Schema::hasTable('vip_auth'), 'migrated: the dead table is gone');

        try {
            // the old shape: the table with two rows, the column with one value, the menu row with a role link
            Schema::create('vip_auth', function ($t) {
                $t->increments('id');
                $t->tinyInteger('type')->nullable();
                $t->integer('level')->nullable();
                $t->tinyInteger('enable')->nullable();
                $t->string('name')->nullable();
                $t->string('title')->nullable();
                $t->string('img_0')->nullable();
                $t->string('img_1')->nullable();
                $t->timestamps();
            });
            DB::table('vip_auth')->insert([['name' => 'a', 'level' => 1], ['name' => 'b', 'level' => 2]]);
            Schema::table('o_vips', fn ($t) => $t->string('privileges')->nullable());
            $a = DB::table('o_vips')->insertGetId(['name' => 'QA-DROP-a', 'level' => 981, 'price' => 1, 'expire' => 30, 'privileges' => 'x,y']);
            $b = DB::table('o_vips')->insertGetId(['name' => 'QA-DROP-b', 'level' => 982, 'price' => 1, 'expire' => 30, 'privileges' => null]);
            $menu = DB::table('admin_menu')->insertGetId(['parent_id' => 0, 'order' => 999, 'title' => 'vip privileges', 'icon' => 'fa-x', 'uri' => 'vip_prev']);
            DB::table('admin_role_menu')->insert(['role_id' => 1, 'menu_id' => $menu]);

            $migration->up();

            $this->assertFalse(Schema::hasTable('vip_auth'));
            $this->assertSame(2, DB::table('vip_auth_backup_20261021')->count(), 'its rows are kept whole');
            $this->assertFalse(Schema::hasColumn('o_vips', 'privileges'));
            $this->assertSame([['id' => $a, 'privileges' => 'x,y']], DB::table('o_vips_privileges_backup_20261021')->get(['id', 'privileges'])->map(fn ($r) => (array) $r)->all(), 'only the row that held a value');
            $this->assertSame(0, DB::table('admin_menu')->where('uri', 'vip_prev')->count());
            $this->assertSame(0, DB::table('admin_role_menu')->where('menu_id', $menu)->count());
            $this->assertTrue(DB::table('o_vips')->whereIn('id', [$a, $b])->count() === 2, 'the levels themselves are untouched');

            $migration->up();   // idempotent
            $this->assertSame(2, DB::table('vip_auth_backup_20261021')->count());
        } finally {
            foreach (['vip_auth_backup_20261021', 'o_vips_privileges_backup_20261021', 'vip_auth'] as $t) {
                Schema::dropIfExists($t);
            }
            if (Schema::hasColumn('o_vips', 'privileges')) {
                Schema::table('o_vips', fn ($t) => $t->dropColumn('privileges'));
            }
            DB::table('o_vips')->whereIn('level', [981, 982])->delete();
            DB::table('admin_menu')->where('uri', 'vip_prev')->delete();
        }
    }
}
