<?php

declare(strict_types=1);

namespace Tests\Feature\Features;

use App\Features\PanelMenuGate;
use App\Models\Admin;
use App\Services\Admin\MenuVisibility;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * A menu entry a feature declares with `platform_only: true` is drawn for the administrator role and for a role that holds `*`, and for nobody
 * else: not by a permission of the same name, not by a role binding. A row with no such flag is judged exactly as before. The uri tells the row
 * (the feature.json files are the truth), a throw-away module folder stands for the feature.
 */
final class PlatformOnlyMenuRowTest extends TestCase
{
    use DatabaseTransactions;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = storage_path('framework/testing/pom-' . uniqid());
        mkdir($this->dir . '/PomDemo', 0777, true);
        file_put_contents($this->dir . '/PomDemo/feature.json', json_encode(['slug' => 'pom_demo', 'slots' => ['panel_menu' => [[
            'title' => 'Pom', 'children' => [
                ['title' => 'Prices', 'uri' => 'pom-prices', 'platform_only' => true],
                ['title' => 'Plain', 'uri' => 'pom-plain', 'permission' => 'pom.plain'],
                ['title' => 'Off', 'uri' => 'pom-off', 'permission' => 'pom.off', 'platform_only' => false],
            ],
        ]]]]));
        file_put_contents($this->dir . '/statuses.json', json_encode(['PomDemo' => true]));
        PanelMenuGate::useDefault(new PanelMenuGate($this->dir, $this->dir . '/statuses.json'));
    }

    protected function tearDown(): void
    {
        PanelMenuGate::useDefault(null);
        @unlink($this->dir . '/PomDemo/feature.json');
        @rmdir($this->dir . '/PomDemo');
        @unlink($this->dir . '/statuses.json');
        @rmdir($this->dir);
        parent::tearDown();
    }

    /** an admin account with one role of the given slug, holding the given permission slugs */
    private function admin(string $roleSlug, array $permissions): Admin
    {
        $tag = uniqid();
        $id = DB::table('admin_users')->insertGetId(['email' => "pom-{$tag}@example.test", 'password' => bcrypt('x'), 'name' => 'pom', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        $role = DB::table('admin_roles')->where('slug', $roleSlug)->value('id')
            ?? DB::table('admin_roles')->insertGetId(['name' => "pom {$tag}", 'slug' => $roleSlug, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_users')->insert(['role_id' => $role, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($permissions as $slug) {
            $perm = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?? DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->insertOrIgnore(['role_id' => $role, 'permission_id' => $perm, 'created_at' => now(), 'updated_at' => now()]);
        }

        return Admin::find($id);
    }

    private function item(string $uri, ?string $permission = null, array $roles = []): array
    {
        return ['id' => 99999001, 'uri' => $uri, 'title' => 'x', 'permission' => $permission, 'roles' => $roles];
    }

    public function test_the_uri_of_a_platform_only_entry_is_told_from_the_feature_files(): void
    {
        $gate = PanelMenuGate::default();

        $this->assertTrue($gate->isPlatformOnly($this->item('pom-prices')));
        $this->assertTrue($gate->isPlatformOnly($this->item('/pom-prices')));
        $this->assertFalse($gate->isPlatformOnly($this->item('pom-plain')));
        $this->assertFalse($gate->isPlatformOnly($this->item('pom-off')), 'platform_only false is no flag');
        $this->assertFalse($gate->isPlatformOnly($this->item('pom-unknown')));
        $this->assertFalse($gate->isPlatformOnly(['id' => 1, 'title' => 'a section', 'uri' => null]));
    }

    public function test_only_the_administrator_role_and_the_star_grant_see_it(): void
    {
        $administrator = $this->admin('administrator', []);
        $star = $this->admin('pom-star-' . uniqid(), ['*']);
        $holder = $this->admin('pom-holder-' . uniqid(), ['pom.prices', 'wallet.settings']);

        $this->assertTrue(MenuVisibility::canSee($administrator, $this->item('pom-prices')));
        $this->assertTrue(MenuVisibility::canSee($star, $this->item('pom-prices')));
        $this->assertFalse(MenuVisibility::canSee($holder, $this->item('pom-prices', 'wallet.settings')), 'a permission of the same name does not show it');
        $this->assertFalse(MenuVisibility::canSee($holder, $this->item('pom-prices', 'pom.prices')));
    }

    public function test_a_role_binding_does_not_show_it_either(): void
    {
        $slug = 'pom-bound-' . uniqid();
        $holder = $this->admin($slug, []);

        $this->assertFalse(MenuVisibility::canSee($holder, $this->item('pom-prices', null, [['slug' => $slug]])));
        $this->assertTrue(MenuVisibility::canSee($holder, $this->item('pom-other', null, [['slug' => $slug]])), 'a row with no flag keeps its binding');
    }

    public function test_seventy_questions_read_the_feature_files_once(): void
    {
        // the sidebar asks once per menu row (70 on a page): the files and their times are read once per memo window, not once per question
        \Illuminate\Support\Facades\Cache::partialMock()->shouldReceive('remember')->once()->andReturnUsing(fn ($key, $ttl, $callback) => $callback());
        $gate = PanelMenuGate::default();

        for ($i = 0; $i < 70; $i++) {
            $this->assertTrue($gate->isPlatformOnly($this->item('pom-prices')));
            $this->assertFalse($gate->isPlatformOnly($this->item('pom-plain')));
        }
    }

    public function test_forget_makes_the_next_question_read_the_files_again(): void
    {
        \Illuminate\Support\Facades\Cache::partialMock()->shouldReceive('remember')->twice()->andReturnUsing(fn ($key, $ttl, $callback) => $callback());
        $gate = PanelMenuGate::default();

        $this->assertFalse($gate->isPlatformOnly($this->item('pom-late')));
        file_put_contents($this->dir . '/PomDemo/feature.json', json_encode(['slug' => 'pom_demo', 'slots' => ['panel_menu' => [['title' => 'Pom', 'children' => [['title' => 'Late', 'uri' => 'pom-late', 'platform_only' => true]]]]]]));
        $this->assertFalse($gate->isPlatformOnly($this->item('pom-late')), 'inside the memo window the answer stands');

        PanelMenuGate::forget();

        $this->assertTrue($gate->isPlatformOnly($this->item('pom-late')), 'after forget() the files are read again');
    }

    public function test_a_row_with_no_flag_is_judged_as_before(): void
    {
        $holder = $this->admin('pom-holder2-' . uniqid(), ['pom.plain']);
        $none = $this->admin('pom-none-' . uniqid(), []);

        $this->assertTrue(MenuVisibility::canSee($holder, $this->item('pom-plain', 'pom.plain')));
        $this->assertFalse(MenuVisibility::canSee($none, $this->item('pom-plain', 'pom.plain')));
    }
}
