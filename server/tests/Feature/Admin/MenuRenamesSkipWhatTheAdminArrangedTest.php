<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use Database\Seeders\AdminMenuRebuildSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * What the admin arranged or renamed in Menu Order stays after every update. The rebuild seeder runs on every deploy and
 * renames a few old titles; a row the admin has touched (arranged = 1) is his, even when the name he picked is the old name.
 */
final class MenuRenamesSkipWhatTheAdminArrangedTest extends TestCase
{
    use DatabaseTransactions;

    private function clear(): void
    {
        DB::table('admin_menu')->whereIn('uri', ['settings', 'trashed-users', 'auth/menu'])->delete();
        DB::table('admin_menu')->where('parent_id', 0)->whereIn('title', ['Admin', 'Dashboard', 'Settings'])->whereNull('uri')->delete();
    }

    private function row(array $attrs): int
    {
        return (int) DB::table('admin_menu')->insertGetId($attrs + ['parent_id' => 0, 'order' => 9000, 'title' => 'x', 'icon' => 'fa-x', 'uri' => null, 'arranged' => 0, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function seeder(string $method): void
    {
        $m = new \ReflectionMethod(AdminMenuRebuildSeeder::class, $method);
        $m->invoke(new AdminMenuRebuildSeeder());
    }

    private function title(int $id): string
    {
        return (string) DB::table('admin_menu')->where('id', $id)->value('title');
    }

    public function test_a_settings_page_the_admin_arranged_keeps_the_old_name_he_chose_and_an_untouched_one_is_renamed(): void
    {
        $this->clear();
        $section = $this->row(['title' => 'Settings']);

        $mine = $this->row(['parent_id' => $section, 'title' => 'Settings', 'uri' => 'settings', 'arranged' => 1]);
        $this->seeder('applyRetiredMenuRows');
        $this->assertSame('Settings', $this->title($mine), 'his choice stays');

        DB::table('admin_menu')->where('id', $mine)->update(['arranged' => 0]);
        $this->seeder('applyRetiredMenuRows');
        $this->assertSame('General Settings', $this->title($mine), 'an untouched row still follows the code');
    }

    public function test_the_deleted_accounts_and_menu_order_renames_skip_an_arranged_row(): void
    {
        $this->clear();
        $trashed = $this->row(['title' => 'Trashed Users', 'uri' => 'trashed-users', 'arranged' => 1]);
        $menu = $this->row(['title' => 'Menu', 'uri' => 'auth/menu', 'arranged' => 1]);

        $this->seeder('applyRetiredMenuRows');
        $this->assertSame('Trashed Users', $this->title($trashed));
        $this->assertSame('Menu', $this->title($menu));

        DB::table('admin_menu')->whereIn('id', [$trashed, $menu])->update(['arranged' => 0]);
        $this->seeder('applyRetiredMenuRows');
        $this->assertSame('Deleted Accounts', $this->title($trashed));
        $this->assertSame('Menu Order', $this->title($menu));
    }

    public function test_the_admin_section_rename_skips_an_arranged_section(): void
    {
        $this->clear();
        $admin = $this->row(['title' => 'Admin', 'arranged' => 1]);

        $this->seeder('renameAdminSection');
        $this->assertSame('Admin', $this->title($admin));

        DB::table('admin_menu')->where('id', $admin)->update(['arranged' => 0]);
        $this->seeder('renameAdminSection');
        $this->assertSame('Users & Permissions', $this->title($admin));
    }

    public function test_the_dashboard_section_gets_its_uri_only_when_the_admin_did_not_arrange_it(): void
    {
        $this->clear();
        $dash = $this->row(['title' => 'Dashboard', 'arranged' => 1]);

        $this->seeder('mergeLeftoverSections');
        $this->assertNull(DB::table('admin_menu')->where('id', $dash)->value('uri'));

        DB::table('admin_menu')->where('id', $dash)->update(['arranged' => 0]);
        $this->seeder('mergeLeftoverSections');
        $this->assertSame('/', DB::table('admin_menu')->where('id', $dash)->value('uri'));
    }
}
