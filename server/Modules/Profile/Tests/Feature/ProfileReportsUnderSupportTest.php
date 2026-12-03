<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature;

use App\Features\PanelMenuGate;
use App\Features\PanelSlotsApplier;
use App\Models\AppFeature;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The owner (2026-11-14): the profile reports page is drawn under the Support section. Support installed: its section holds the page, ahead
 * of its settings page. Support not installed: the profile plants a Support section of its own holding the page (it never disappears). A
 * server that already drew the page under "Profile" is moved by the 2026_11_14_100000 migration.
 */
final class ProfileReportsUnderSupportTest extends TestCase
{
    use DatabaseTransactions;

    private const MIGRATION = 'Modules/Profile/Database/Migrations/2026_11_14_100000_move_the_profile_reports_page_under_support.php';

    private function manifest(string $slug): array
    {
        foreach (PanelMenuGate::manifests(base_path('Modules')) as $m) {
            if (($m['slug'] ?? null) === $slug) {
                return $m;
            }
        }
        $this->fail("no manifest for {$slug}");
    }

    private function wipeSections(): void
    {
        $ids = DB::table('admin_menu')->where('parent_id', 0)->whereIn('title', ['Support', 'Profile'])->pluck('id');
        DB::table('admin_menu')->whereIn('parent_id', $ids)->delete();
        DB::table('admin_menu')->whereIn('id', $ids)->delete();
        DB::table('admin_menu')->where('uri', 'profile/reports')->delete();
    }

    /** @return list<string> */
    private function titlesOf(string $section): array
    {
        $id = DB::table('admin_menu')->where('parent_id', 0)->where('title', $section)->value('id');

        return $id ? DB::table('admin_menu')->where('parent_id', $id)->orderBy('order')->orderBy('id')->pluck('title')->all() : [];
    }

    public function test_with_support_installed_the_reports_page_is_in_its_section_before_its_settings(): void
    {
        $this->wipeSections();
        (new PanelSlotsApplier())->apply($this->manifest('customer_service'), 'customer_service');
        (new PanelSlotsApplier())->apply($this->manifest('profile'), 'profile');

        $support = $this->titlesOf('Support');
        $this->assertContains('Profile Reports', $support);
        $this->assertContains('Support chats', $support);
        $this->assertGreaterThan(array_search('Profile Reports', $support, true), array_search('Support settings', $support, true), 'the settings page stays last');
        $this->assertSame([], $this->titlesOf('Profile'), 'no Profile section is drawn for the page any more');
        $this->assertSame(1, DB::table('admin_menu')->where('uri', 'profile/reports')->count());
    }

    public function test_without_support_the_profile_plants_a_support_section_and_the_page_is_not_lost(): void
    {
        $this->wipeSections();
        (new PanelSlotsApplier())->apply($this->manifest('profile'), 'profile');

        $this->assertSame(['Profile Reports'], $this->titlesOf('Support'));
        $row = DB::table('admin_menu')->where('uri', 'profile/reports')->first();
        $this->assertSame('profile.browse-reports', $row->permission, 'the permission is the same');
    }

    public function test_the_page_keeps_its_route_and_permission_and_names_are_translated(): void
    {
        $profile = $this->manifest('profile');
        $section = $profile['slots']['panel_menu'][0];
        $this->assertSame('Support', $section['title']);
        $this->assertSame('profile/reports', $section['children'][0]['uri']);
        $this->assertSame('profile.browse-reports', $section['children'][0]['permission']);
        $this->assertSame('الدعم', json_decode((string) file_get_contents(base_path('resources/lang/ar.json')), true)['Support']);
        $this->assertSame('بلاغات البروفايل', json_decode((string) file_get_contents(base_path('Modules/Profile/Resources/lang/ar.json')), true)['Profile Reports']);
    }

    private function oldServer(int $arranged = 0): array
    {
        $this->wipeSections();
        (new PanelSlotsApplier())->apply($this->manifest('customer_service'), 'customer_service');
        $profile = (int) DB::table('admin_menu')->insertGetId(['parent_id' => 0, 'order' => 90, 'title' => 'Profile', 'icon' => 'fa-user', 'uri' => null, 'created_at' => now(), 'updated_at' => now()]);
        $row = (int) DB::table('admin_menu')->insertGetId(['parent_id' => $profile, 'order' => 1, 'title' => 'Profile Reports', 'icon' => 'fa-bars', 'uri' => 'profile/reports', 'permission' => 'profile.browse-reports', 'arranged' => $arranged, 'created_at' => now(), 'updated_at' => now()]);

        return [$profile, $row];
    }

    public function test_the_migration_moves_an_old_server_row_under_support_and_drops_the_empty_profile_section(): void
    {
        [$profile, $row] = $this->oldServer();
        $support = (int) DB::table('admin_menu')->where('parent_id', 0)->where('title', 'Support')->value('id');

        (require base_path(self::MIGRATION))->up();
        (require base_path(self::MIGRATION))->up();

        $this->assertSame($support, (int) DB::table('admin_menu')->where('id', $row)->value('parent_id'));
        $this->assertFalse(DB::table('admin_menu')->where('id', $profile)->exists());
        $kids = $this->titlesOf('Support');
        $this->assertLessThan(array_search('Support settings', $kids, true), array_search('Profile Reports', $kids, true));
    }

    public function test_the_migration_leaves_a_row_the_owner_arranged_and_a_server_without_support(): void
    {
        [$profile, $row] = $this->oldServer(1);
        (require base_path(self::MIGRATION))->up();
        $this->assertSame($profile, (int) DB::table('admin_menu')->where('id', $row)->value('parent_id'));

        [$profile, $row] = $this->oldServer(0);
        DB::table('admin_menu')->where('parent_id', 0)->where('title', 'Support')->update(['title' => 'Support QA']);
        (require base_path(self::MIGRATION))->up();
        $this->assertSame($profile, (int) DB::table('admin_menu')->where('id', $row)->value('parent_id'), 'no Support section: the page stays visible where it is');
    }
    public function test_the_migration_keeps_the_other_page_of_the_profile_section(): void
    {
        [$profile, $row] = $this->oldServer();
        $other = (int) DB::table('admin_menu')->insertGetId(['parent_id' => $profile, 'order' => 2, 'title' => 'Profile Other', 'icon' => 'fa-bars', 'uri' => 'profile/other-qa', 'created_at' => now(), 'updated_at' => now()]);

        (require base_path(self::MIGRATION))->up();

        $this->assertSame($profile, (int) DB::table('admin_menu')->where('id', $other)->value('parent_id'));
        $this->assertTrue(DB::table('admin_menu')->where('id', $profile)->exists(), 'a Profile section that still holds a page stays');
    }

    public function test_the_role_binding_of_the_page_stays_and_the_binding_of_the_removed_empty_section_goes(): void
    {
        [$profile, $row] = $this->oldServer();
        $role = (int) DB::table('admin_roles')->insertGetId(['name' => 'qa role', 'slug' => 'qa-role-' . uniqid(), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_menu')->insert([['role_id' => $role, 'menu_id' => $row], ['role_id' => $role, 'menu_id' => $profile]]);

        (require base_path(self::MIGRATION))->up();

        $this->assertTrue(DB::table('admin_role_menu')->where('role_id', $role)->where('menu_id', $row)->exists(), 'the page keeps its role binding');
        $this->assertFalse(DB::table('admin_role_menu')->where('menu_id', $profile)->exists(), 'the empty section is gone with its binding');
    }

    public function test_an_empty_section_with_another_title_is_not_removed(): void
    {
        [$profile, $row] = $this->oldServer();
        DB::table('admin_menu')->where('id', $profile)->update(['title' => 'Members']);

        (require base_path(self::MIGRATION))->up();

        $this->assertTrue(DB::table('admin_menu')->where('id', $profile)->exists(), 'only the Profile section is removed when it is left empty');
        $this->assertSame([], DB::table('admin_menu')->where('parent_id', $profile)->pluck('id')->all());
    }

    public function test_the_move_never_shifts_a_row_the_owner_arranged(): void
    {
        [$profile, $row] = $this->oldServer();
        $support = (int) DB::table('admin_menu')->where('parent_id', 0)->where('title', 'Support')->value('id');
        $settings = DB::table('admin_menu')->where('parent_id', $support)->where('title', 'Support settings')->first();
        $mine = (int) DB::table('admin_menu')->insertGetId(['parent_id' => $support, 'order' => (int) $settings->order + 1, 'title' => 'QA Arranged', 'icon' => 'fa-bars', 'uri' => 'qa-arranged-1114', 'arranged' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $before = (int) DB::table('admin_menu')->where('id', $mine)->value('order');

        (require base_path(self::MIGRATION))->up();

        $this->assertSame($before, (int) DB::table('admin_menu')->where('id', $mine)->value('order'), 'a hand-arranged row keeps its order');
        $this->assertSame($support, (int) DB::table('admin_menu')->where('id', $row)->value('parent_id'));
    }

    /** the sidebar's gate, as a server whose modules are the given ones (the real manifests, a statuses file of its own) */
    private function gateWith(array $statuses): PanelMenuGate
    {
        $file = storage_path('framework/testing/profile-reports-statuses-' . uniqid() . '.json');
        @mkdir(dirname($file), 0777, true);
        file_put_contents($file, json_encode($statuses));
        $this->beforeApplicationDestroyed(fn () => @unlink($file));

        return new PanelMenuGate(base_path('Modules'), $file);
    }

    private function plantBoth(): int
    {
        $this->wipeSections();
        (new PanelSlotsApplier())->apply($this->manifest('customer_service'), 'customer_service');
        (new PanelSlotsApplier())->apply($this->manifest('profile'), 'profile');
        AppFeature::query()->updateOrCreate(['slug' => 'profile'], ['status' => 1, 'name' => 'profile']);
        \Illuminate\Support\Facades\Cache::forget('app_feature_status_profile');

        return (int) DB::table('admin_menu')->where('parent_id', 0)->where('title', 'Support')->value('id');
    }

    public function test_support_closed_the_section_stays_drawn_for_the_reports_page_and_its_own_pages_are_hidden(): void
    {
        $support = $this->plantBoth();
        $gate = $this->gateWith(['Profile' => true, 'CustomerService' => false]);

        $hidden = $gate->hiddenIds();

        $this->assertArrayNotHasKey($support, $hidden, 'the Support section is drawn: the reports page of an open feature is in it');
        $this->assertArrayHasKey((int) DB::table('admin_menu')->where('uri', 'support-chats')->value('id'), $hidden, 'the closed Support feature\'s own pages stay hidden');
        $this->assertArrayNotHasKey((int) DB::table('admin_menu')->where('uri', 'profile/reports')->value('id'), $hidden);
    }

    public function test_everything_closed_the_section_is_hidden_with_the_page(): void
    {
        $support = $this->plantBoth();
        $gate = $this->gateWith(['Profile' => false, 'CustomerService' => false]);

        $hidden = $gate->hiddenIds();

        $this->assertArrayHasKey($support, $hidden);
        $this->assertArrayHasKey((int) DB::table('admin_menu')->where('uri', 'profile/reports')->value('id'), $hidden);
    }

    public function test_no_support_feature_at_all_the_section_the_profile_planted_is_drawn(): void
    {
        $this->wipeSections();
        (new PanelSlotsApplier())->apply($this->manifest('profile'), 'profile');
        AppFeature::query()->updateOrCreate(['slug' => 'profile'], ['status' => 1, 'name' => 'profile']);
        \Illuminate\Support\Facades\Cache::forget('app_feature_status_profile');
        $support = (int) DB::table('admin_menu')->where('parent_id', 0)->where('title', 'Support')->value('id');

        $this->assertArrayNotHasKey($support, $this->gateWith(['Profile' => true, 'CustomerService' => false])->hiddenIds());
    }
}
