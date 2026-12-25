<?php

namespace Modules\VoiceRooms\Tests\Feature\Charisma;

use App\Models\Admin;
use App\Models\Setting;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The charisma-levels sidebar entry follows the charisma_badge setting, read when the menu draws
 * (the rooms' CharismaRegistrar::boot does not copy it into config: boot must not need the database).
 */
class CharismaMenuEntryFollowsSettingTest extends TestCase
{
    use ProvisionsAdminRbac;
    use DatabaseTransactions;

    private function render(string $view): string
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'qa-charisma-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA-Charisma',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert([
            'role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        Admin::flushAllCachedPermissions();

        $this->app['auth']->forgetGuards();
        $this->actingAs(Admin::findOrFail($id), 'admin');

        $items = [
            ['id' => 9001, 'title' => 'Charisma Levels', 'uri' => 'charisma-levels', 'icon' => 'fa-bars', 'children' => []],
            ['id' => 9002, 'title' => 'Other Entry', 'uri' => 'qa-other-entry', 'icon' => 'fa-bars', 'children' => []],
        ];

        return Blade::render("@each('{$view}', \$items, 'item')", ['items' => $items]);
    }

    private function setBadge(string $value): void
    {
        Setting::updateOrCreate(['key' => 'charisma_badge'], ['value' => $value]);
        SettingsService::forgetSettingCaches('charisma_badge');
    }

    /** @return array<string, array{string}> */
    public static function menus(): array
    {
        return ['vendor.admin.partials.menu' => ['vendor.admin.partials.menu'], 'admin.views.partials.menu' => ['admin.views.partials.menu']];
    }

    /** @dataProvider menus */
    public function test_the_entry_is_hidden_while_the_badge_is_off_and_shown_while_it_is_on(string $view): void
    {
        $this->setBadge('0');
        $off = $this->render($view);
        $this->assertStringContainsString('Other Entry', $off, 'the menu drew at all');
        $this->assertStringNotContainsString('Charisma Levels', $off);

        $this->setBadge('1');
        $on = $this->render($view);
        $this->assertStringContainsString('Charisma Levels', $on);
    }
}
