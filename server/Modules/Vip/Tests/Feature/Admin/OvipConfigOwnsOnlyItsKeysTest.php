<?php

namespace Modules\Vip\Tests\Feature\Admin;

use App\Helpers\Common;
use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Vip\Http\Controllers\web\OvipConfigController;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * voice-room/meow-live-backend#593 (same pattern as #577). OvipConfigController::ovipConfig (was the Public module's UpgradeLevelController)
 * wrote every key of the request into `configs` and forgot the cache slot of the same name,
 * so any holder of edit-ovip-settings could create or overwrite any configs row and flush any
 * cache key. It now owns an explicit list (the inputs of the forms that post to
 * admin.ovip-config), refuses the rest with 422 BEFORE anything is written or forgotten, and
 * never accepts a \App\Services\Settings\SensitiveKeyGuard::protectedKeys() key even if it were added to the list.
 */
class OvipConfigOwnsOnlyItsKeysTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private function platformAdmin(): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'i593_' . uniqid(), 'password' => bcrypt('x'), 'name' => 'issue 593',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert([
            'role_id' => $this->adminRoleId('administrator', ['name' => 'Administrator']),
            'user_id' => $id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return Admin::findOrFail($id);
    }

    private function save(array $data, string $query = '')
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($this->platformAdmin(), 'admin')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
            ->post('/admin/ovip-config' . $query, $data + ['_token' => csrf_token()]);
    }

    private function config(string $name): ?string
    {
        return DB::table('configs')->where('name', $name)->value('value');
    }

    public function test_a_key_the_screen_does_not_own_is_refused_not_written_and_its_cache_slot_survives(): void
    {
        $name = 'i593_foreign_' . uniqid();
        Cache::put($name, 'keep', 600);

        $response = $this->save([$name => 'pwned']);

        $this->assertSame(422, $response->getStatusCode());
        $this->assertFalse(DB::table('configs')->where('name', $name)->exists(), 'an unowned key was written to configs');
        $this->assertSame('keep', Cache::get($name), 'an unowned key had its cache slot forgotten');
    }

    public function test_a_plain_form_post_is_sent_back_with_the_error_and_nothing_is_written(): void
    {
        $name = 'i593_form_' . uniqid();
        $this->app['auth']->forgetGuards();

        $response = $this->actingAs($this->platformAdmin(), 'admin')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->post('/admin/ovip-config', [$name => 'x', '_token' => csrf_token()]);

        $response->assertSessionHasErrors($name);
        $this->assertFalse(DB::table('configs')->where('name', $name)->exists());
    }

    public function test_a_foreign_key_next_to_a_legit_one_stops_the_whole_save(): void
    {
        DB::table('configs')->updateOrInsert(['name' => 'enable_vip_auto'], ['value' => '0']);

        $response = $this->save(['enable_vip_auto' => '1', 'i593_foreign' => 'x']);

        $this->assertSame(422, $response->getStatusCode());
        $this->assertSame('0', $this->config('enable_vip_auto'), 'the legit half of a refused request was still saved');
    }

    public function test_an_existing_foreign_config_row_cannot_be_overwritten(): void
    {
        DB::table('configs')->updateOrInsert(['name' => 'i593_existing'], ['value' => 'original']);

        $this->save(['i593_existing' => 'changed']);

        $this->assertSame('original', $this->config('i593_existing'));
    }

    public function test_protected_money_keys_are_refused(): void
    {
        foreach (\App\Services\Settings\SensitiveKeyGuard::protectedKeys() as $key) {
            $response = $this->save([$key => '1']);

            $this->assertSame(422, $response->getStatusCode(), $key);
            $this->assertFalse(DB::table('configs')->where('name', $key)->exists(), "{$key} reached configs");
        }
    }

    public function test_no_owned_key_is_a_protected_key(): void
    {
        $this->assertSame([], array_values(array_intersect(OvipConfigController::OWNED_KEYS, \App\Services\Settings\SensitiveKeyGuard::protectedKeys())));
    }

    public function test_the_screens_own_keys_are_still_saved_and_the_page_fields_are_not_stored(): void
    {
        $response = $this->save([
            'enable_vip_auto' => '0',
            'current_tab' => 'work', 'inner_tab_type' => 'x', 'test_calco' => '1',
        ]);

        $this->assertLessThan(400, $response->getStatusCode());
        $this->assertSame('0', $this->config('enable_vip_auto'));
        foreach (['current_tab', 'inner_tab_type', 'test_calco', '_token'] as $pageField) {
            $this->assertFalse(DB::table('configs')->where('name', $pageField)->exists(), "{$pageField} was stored");
        }
    }

    public function test_an_array_value_for_an_owned_key_is_refused_and_nothing_is_written(): void
    {
        DB::table('configs')->updateOrInsert(['name' => 'enable_vip_auto'], ['value' => 'orig']);

        $response = $this->save(['enable_vip_auto' => ['a' => 'b']]);

        $this->assertSame(422, $response->getStatusCode());
        $this->assertSame('orig', $this->config('enable_vip_auto'));
    }

    public function test_look_alike_key_spellings_sent_as_json_are_refused_and_do_not_touch_the_owned_row(): void
    {
        DB::table('configs')->updateOrInsert(['name' => 'enable_vip_auto'], ['value' => 'orig']);

        foreach (['Enable_Vip_Auto', 'ENABLE_VIP_AUTO', ' enable_vip_auto', 'enable_vip_auto ', "enable_vip_auto\0", "enable_vip_auto\n", 'enable_vip_auto_', 'enable-vip-auto', ''] as $key) {
            $this->app['auth']->forgetGuards();
            $response = $this->actingAs($this->platformAdmin(), 'admin')
                ->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
                ->postJson('/admin/ovip-config', [$key => 'pwn', '_token' => csrf_token()]);

            $this->assertSame(422, $response->getStatusCode(), 'accepted: ' . json_encode($key));
        }

        $this->assertSame('orig', $this->config('enable_vip_auto'));
    }

    public function test_a_key_in_the_query_string_is_refused(): void
    {
        $response = $this->save(['enable_vip_auto' => '1'], '?evil_qs=1');

        $this->assertSame(422, $response->getStatusCode());
        $this->assertFalse(DB::table('configs')->where('name', 'evil_qs')->exists());
    }

    public function test_the_list_is_exactly_what_the_vip_form_posts_here(): void
    {
        // vip_settings: its only form posts to admin.ovip-config.
        preg_match_all('~name="([a-z_]+)"~', file_get_contents(base_path('Modules/Vip/Resources/views/vip_settings.blade.php')), $m);
        $posted = array_values(array_unique($m[1]));

        $this->assertSame([], array_values(array_diff(OvipConfigController::OWNED_KEYS, $posted)), 'the list names a key no form posts');
        $this->assertSame([], array_values(array_diff($posted, OvipConfigController::OWNED_KEYS)), 'a form posts a key the list does not own, so saving it would 422');
    }

    public function test_the_xp_rates_are_not_saved_here_any_more_they_are_the_levels_own(): void
    {
        foreach (['exp_cp_percentage', 'exp_charge_percentage'] as $key) {
            $this->assertSame(422, $this->save([$key => '3'])->getStatusCode(), $key);
        }
    }
}
