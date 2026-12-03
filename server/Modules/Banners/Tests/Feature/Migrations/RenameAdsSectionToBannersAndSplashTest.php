<?php

namespace Modules\Banners\Tests\Feature\Migrations;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * voice-room/meow-live-backend#573: the "Ads" sidebar section and the
 * "Advertisements" permission category become "Banners & Splash". The rename
 * must keep every id and every grant, be safe to run twice, reverse in down(),
 * and never touch a LEAF page that happens to be titled "Ads".
 * DML only, so DatabaseTransactions rolls everything back.
 */
class RenameAdsSectionToBannersAndSplashTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private int $sectionId;
    private int $permId;
    private int $roleId;
    private int $leafId;

    private function migration(): object
    {
        return require base_path('Modules/Banners/Database/Migrations/2026_10_06_100000_rename_ads_section_to_banners_and_splash.php');
    }

    /** An install seeded BEFORE the rename: old section title, old category, a role with a grant. */
    protected function setUp(): void
    {
        parent::setUp();

        DB::table('admin_menu')->where('title', 'Banners & Splash')->whereNull('uri')->update(['title' => 'Ads']);
        DB::table('admin_permissions')->where('category', 'Banners & Splash')->update(['category' => 'Advertisements']);
        DB::table('role_categories')->where('slug', 'Banners & Splash')->update(['slug' => 'Advertisements', 'name_en' => 'Advertisements']);

        $this->sectionId = (int) DB::table('admin_menu')->where('title', 'Ads')->whereNull('uri')->value('id');
        if ($this->sectionId === 0) {
            // an unseeded database has no sidebar: build the pre-rename section row here (rolled back with the test)
            $this->sectionId = (int) DB::table('admin_menu')->insertGetId([
                'parent_id' => 0, 'order' => 98, 'title' => 'Ads', 'icon' => 'fa-bullhorn',
                'uri' => null, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $this->assertGreaterThan(0, $this->sectionId);

        $this->permId = DB::table('admin_permissions')->insertGetId([
            'name' => 'Browse names-test-gate', 'slug' => 'browse-names-test-gate',
            'category' => 'Advertisements', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->roleId = $this->adminRoleId('names-test-role', ['name' => 'names-test-role']);
        DB::table('admin_role_permissions')->insert([
            'role_id' => $this->roleId, 'permission_id' => $this->permId, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->leafId = DB::table('admin_menu')->insertGetId([
            'parent_id' => $this->sectionId, 'order' => 99, 'title' => 'Ads', 'icon' => 'fa-tag',
            'uri' => 'a-leaf-page-called-ads', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function state(): array
    {
        return [
            'section' => DB::table('admin_menu')->where('id', $this->sectionId)->value('title'),
            'leaf' => (array) DB::table('admin_menu')->where('id', $this->leafId)->first(['title', 'uri', 'parent_id']),
            'perm' => (array) DB::table('admin_permissions')->where('id', $this->permId)->first(['id', 'slug', 'category']),
            'grant' => DB::table('admin_role_permissions')->where('role_id', $this->roleId)->pluck('permission_id')->all(),
            'cat' => DB::table('role_categories')->whereIn('slug', ['Advertisements', 'Banners & Splash'])->pluck('slug')->unique()->values()->all(),
        ];
    }

    public function test_rename_keeps_ids_and_grants_and_sets_the_new_names(): void
    {
        $this->migration()->up();
        $s = $this->state();

        $this->assertSame('Banners & Splash', $s['section']);
        $this->assertSame($this->sectionId, (int) DB::table('admin_menu')->where('title', 'Banners & Splash')->whereNull('uri')->value('id'));
        $this->assertSame('Banners & Splash', $s['perm']['category']);
        $this->assertSame($this->permId, (int) $s['perm']['id']);
        $this->assertSame('browse-names-test-gate', $s['perm']['slug']);
        $this->assertSame([$this->permId], array_map('intval', $s['grant']), 'the role keeps its grant');
        $this->assertNotContains('Advertisements', $s['cat']);
        $this->assertSame(0, DB::table('admin_menu')->where('title', 'Ads')->whereNull('uri')->count());
    }

    public function test_running_up_twice_changes_nothing_more(): void
    {
        $this->migration()->up();
        $once = $this->state();
        $this->migration()->up();

        $this->assertSame($once, $this->state());
    }

    public function test_down_restores_the_old_names(): void
    {
        $this->migration()->up();
        $this->migration()->down();
        $s = $this->state();

        $this->assertSame('Ads', $s['section']);
        $this->assertSame('Advertisements', $s['perm']['category']);
        $this->assertSame([$this->permId], array_map('intval', $s['grant']));
        $this->assertContains('Advertisements', $s['cat']);
    }

    public function test_a_leaf_row_titled_ads_keeps_its_uri_and_title(): void
    {
        $this->migration()->up();

        $leaf = $this->state()['leaf'];
        $this->assertSame('a-leaf-page-called-ads', $leaf['uri']);
        $this->assertSame('Ads', $leaf['title'], 'only section rows (no uri) are renamed');
    }
}
