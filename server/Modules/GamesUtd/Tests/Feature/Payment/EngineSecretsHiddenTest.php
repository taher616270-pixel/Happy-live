<?php

namespace Modules\GamesUtd\Tests\Feature\Payment;

use Modules\GamesUtd\Entities\GameProviderSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * The provider's app_key never reaches the panel HTML, a blank box never wipes a stored value, and a new value is
 * applied. The values are throwaway fixtures.
 */
class EngineSecretsHiddenTest extends RegressionTestCase
{
    use \Modules\GamesUtd\Tests\Support\RequiresFeatures;

    private function sentinel(string $key): string
    {
        return 'FIXTURE-673-' . strtoupper(substr(md5($key), 0, 12));
    }

    private function dom(string $html): \DOMXPath
    {
        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8"?>' . $html);

        return new \DOMXPath($dom);
    }

    private function renderGame(): string
    {
        \Modules\GamesUtd\Entities\GameProviderSetting::updateOrCreate(['provider_code' => 'utd'], ['is_active' => true, 'app_key' => 'sentinel-key']);

        return view('games_utd::admin.settings.game')->render();
    }

    public function test_game_page_does_not_print_app_key(): void
    {
        $html = $this->renderGame();

        $this->assertFalse(str_contains($html, $this->sentinel('app_key')), 'app_key is echoed into the page');
        $nodes = $this->dom($html)->query('//input[@name="app_key"]');
        $this->assertSame(1, $nodes->length);
        $this->assertSame('password', $nodes->item(0)->getAttribute('type'));
        $this->assertSame('', $nodes->item(0)->getAttribute('value'));
        $this->assertFalse($nodes->item(0)->hasAttribute('required'));
    }

    public function test_games_save_blank_app_key_keeps_it_and_a_new_one_applies(): void
    {
        $this->loginAsPanelAdmin();
        $save = fn (array $p) => (new \Modules\GamesUtd\Http\Controllers\Web\GameProviderSettingController())->save(Request::create('/admin/game-provider-setting', 'POST', $p));

        GameProviderSetting::where('provider_code', 'utd')->delete();
        $base = ['provider_code' => 'utd', 'provider_name' => 'UTD Game', 'active' => '1'];

        $save($base + ['app_key' => 'FIRST-673']);
        $this->assertSame('FIRST-673', GameProviderSetting::where('provider_code', 'utd')->value('app_key'), 'first value not saved');

        $save($base + ['app_key' => '']);
        $this->assertSame('FIRST-673', GameProviderSetting::where('provider_code', 'utd')->value('app_key'), 'blank app_key wiped the stored one');

        $save($base + ['app_key' => 'SECOND-673']);
        $this->assertSame('SECOND-673', GameProviderSetting::where('provider_code', 'utd')->value('app_key'), 'new value not applied');
    }

    /** The app-settings form is not a second way to write a provider: nothing of the card reaches the settings table. */
    public function test_the_base_settings_save_writes_nothing_of_the_provider_card_anywhere(): void
    {
        $this->loginAsPanelAdmin();
        GameProviderSetting::where('provider_code', 'utd')->delete();
        $keys = ['provider_code', 'provider_name', 'active', 'app_key'];
        DB::table('settings')->whereIn('key', $keys)->delete();

        (new \App\Http\Controllers\SettingsController())->update(Request::create('/app-settings/update', 'POST', [
            'provider_code' => 'utd', 'provider_name' => 'UTD Game', 'active' => '1', 'app_key' => 'SNEAK-673', 'current_tab' => '',
        ]));

        $this->assertFalse(GameProviderSetting::where('provider_code', 'utd')->exists());
        $this->assertSame(0, DB::table('settings')->whereIn('key', $keys)->count(), 'a field of the provider card was stored as a settings row');
        $this->assertSame(0, DB::table('settings')->where('value', 'SNEAK-673')->count(), 'the provider key was stored in plain text');
    }

    public function test_a_lone_app_key_at_the_generic_settings_save_is_not_stored_either(): void
    {
        $this->loginAsPanelAdmin();
        DB::table('settings')->where('key', 'app_key')->delete();

        (new \App\Http\Controllers\SettingsController())->update(Request::create('/app-settings/update', 'POST', ['app_key' => 'LONE-673', 'current_tab' => '']));

        $this->assertSame(0, DB::table('settings')->where('key', 'app_key')->count());
        $this->assertSame(0, DB::table('settings')->where('value', 'LONE-673')->count());
    }

    private function loginAsPanelAdmin(): void
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'qa-673-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA-673',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('administrator');
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        $permissionId = DB::table('admin_permissions')->insertGetId([
            'name' => 'All permission ' . uniqid(), 'slug' => '*-' . uniqid(),
            'http_method' => '', 'http_path' => '*', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs(\App\Models\Admin::find($adminId), 'admin');
    }
}
