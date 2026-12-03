<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\UsesScratchDatabase;
use Tests\TestCase;

/**
 * 2026_11_05_100000_give_the_six_profile_permissions_their_arabic_name: a server that held the permissions before they had an Arabic name
 * keeps NULL (the panel-slot applier skips a recorded permission), and the migration fills it. It runs on an admin_permissions table of its
 * own in a scratch database, so the real one is never altered.
 */
final class SixPermissionsGetTheirArabicNameMigrationTest extends TestCase
{
    use UsesScratchDatabase;

    private const FILE = 'Modules/Profile/Database/Migrations/2026_11_05_100000_give_the_six_profile_permissions_their_arabic_name.php';

    protected function setUp(): void
    {
        parent::setUp();
        $this->createScratchDatabase('profile_perm_ar');
        Schema::create('admin_permissions', function ($table) {
            $table->id();
            $table->string('slug');
            $table->string('name_ar')->nullable();
        });
    }

    protected function tearDown(): void
    {
        $this->dropScratchDatabase();
        parent::tearDown();
    }

    private function manifestNames(): array
    {
        $manifest = json_decode((string) file_get_contents(base_path('Modules/Profile/feature.json')), true);
        $names = [];
        foreach ($manifest['slots']['panel_permissions'] as $p) {
            if (! empty($p['name_ar'])) {
                $names[$p['key']] = $p['name_ar'];
            }
        }

        return $names;
    }

    public function test_the_arabic_names_are_the_ones_of_the_manifest(): void
    {
        $migration = require base_path(self::FILE);

        $names = $migration::names();
        $this->assertCount(6, $names);
        $this->assertSame($names, array_intersect_key($this->manifestNames(), $names), 'the migration text is the manifest text');
    }

    public function test_a_permission_with_no_arabic_name_gets_it_and_a_name_that_is_there_stays(): void
    {
        $migration = require base_path(self::FILE);
        foreach (array_keys($migration::names()) as $i => $slug) {
            DB::table('admin_permissions')->insert(['slug' => $slug, 'name_ar' => $i % 2 === 0 ? null : '']);
        }
        DB::table('admin_permissions')->insert(['slug' => 'profile.other', 'name_ar' => null]);
        DB::table('admin_permissions')->where('slug', 'profile.browse-reports')->update(['name_ar' => 'اسم كتبه الأدمن']);

        $migration->up();

        $got = DB::table('admin_permissions')->pluck('name_ar', 'slug')->all();
        foreach ($migration::names() as $slug => $nameAr) {
            $this->assertSame($slug === 'profile.browse-reports' ? 'اسم كتبه الأدمن' : $nameAr, $got[$slug], $slug);
        }
        $this->assertNull($got['profile.other'], 'a permission that is not one of the six is not touched');

        $before = $got;
        $migration->up();
        $this->assertSame($before, DB::table('admin_permissions')->pluck('name_ar', 'slug')->all(), 'running it again changes nothing');
    }

    public function test_a_server_with_no_such_table_is_left_alone(): void
    {
        Schema::drop('admin_permissions');
        $migration = require base_path(self::FILE);

        $migration->up();

        $this->assertFalse(Schema::hasTable('admin_permissions'));
    }
}
