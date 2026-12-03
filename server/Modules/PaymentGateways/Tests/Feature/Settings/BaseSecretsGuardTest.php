<?php

namespace Modules\PaymentGateways\Tests\Feature\Settings;

use App\Admin\Controllers\SettingController;
use App\Exceptions\Handler;
use App\Models\Setting;
use Modules\PaymentGateways\Support\GatewaySettingsRule;
use Modules\PaymentGateways\Support\GatewaySecrets;
use Modules\PaymentStripe\Support\StripeKey;
use App\Services\SettingsService;
use App\Support\SettingsGuard;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The secrets that are NOT a gateway's (the base's own: the realtime Pusher secret; Twilio, YouTube and the stream keys are their features' now)
 * were protected only by the gateways' SettingsGuardRule, so a base installed without that feature let a blank write wipe
 * them. The base now protects them itself. Also: no secret name is flashed into the session by a failed validation, and
 * the two unrouted SettingController savers are gone. Each test fails on the parent.
 */
class BaseSecretsGuardTest extends TestCase
{
    use DatabaseTransactions;

    private const NON_GATEWAY = ['pusher_secret'];

    protected function tearDown(): void
    {
        SettingsGuard::flush();
        SettingsGuard::register('payment_gateways', new GatewaySettingsRule());
        parent::tearDown();
    }

    public function test_the_base_owns_the_non_gateway_secrets_with_no_rule_registered(): void
    {
        SettingsGuard::flush();

        $this->assertSame(self::NON_GATEWAY, array_values(array_intersect(SettingsGuard::secretKeys(), self::NON_GATEWAY)));
        foreach (self::NON_GATEWAY as $key) {
            $this->assertTrue(SettingsGuard::ownsKey($key), $key);
            $this->assertTrue(SettingsGuard::ownsKey(' ' . strtoupper($key) . ' '), "$key, other case/spaces");
            foreach (['', '   ', null, SettingsGuard::SECRET_PLACEHOLDER] as $blank) {
                $this->assertTrue(SettingsGuard::keepsStoredOnBlank($key, $blank), "$key blank " . var_export($blank, true));
            }
            $this->assertFalse(SettingsGuard::keepsStoredOnBlank($key, 'a-new-secret'), "$key real value");
        }

        // a gateway's own secret stays the gateways' business (SettingsGuardTest::test_with_no_rule...); the base holds it only through the secrets inventory of an installed add-on
        $this->assertSame(in_array('stripe_secret_key', SettingsGuard::secretKeys(), true), SettingsGuard::keepsStoredOnBlank('stripe_secret_key', ''));
        $this->assertFalse(SettingsGuard::ownsKey('app_title'));
        $this->assertSame(['app_title' => 'x'], SettingsGuard::withoutOwnedKeys(['app_title' => 'x', 'pusher_secret' => 'y'], $stripped));
        $this->assertSame(['pusher_secret'], $stripped);
    }

    public function test_a_blank_write_does_not_wipe_a_non_gateway_secret_without_the_gateways_feature(): void
    {
        SettingsGuard::flush();

        foreach (self::NON_GATEWAY as $key) {
            Setting::query()->updateOrCreate(['key' => $key], ['value' => 'kept-' . $key]);

            (new SettingsService())->set($key, '');
            $this->assertSame('kept-' . $key, Setting::query()->where('key', $key)->value('value'), "$key via SettingsService");

            foreach (['', '  ', null, SettingsGuard::SECRET_PLACEHOLDER] as $blank) {
                $row = Setting::query()->where('key', $key)->firstOrFail();
                $row->value = $blank;
                $row->save();
                $this->assertSame('kept-' . $key, Setting::query()->where('key', $key)->value('value'), "$key via the model, " . var_export($blank, true));
            }

            $row = Setting::query()->where('key', $key)->firstOrFail();
            $row->value = 'rotated';
            $row->save();
            $this->assertSame('rotated', Setting::query()->where('key', $key)->value('value'), "$key a real value is written");
        }
    }

    public function test_the_placeholder_is_the_one_the_secret_boxes_post(): void
    {
        $this->assertSame(StripeKey::PLACEHOLDER, SettingsGuard::SECRET_PLACEHOLDER);
    }

    /** @param array<string,mixed> $posted @return array<string,mixed> what a failed validation flashes back */
    private function flashedAfterAFailedSave(array $posted): array
    {
        $request = \Illuminate\Http\Request::create('/admin/third-party-settings', 'POST', $posted);
        $request->setLaravelSession($this->app['session.store']);
        $this->app->instance('request', $request);

        $response = app(Handler::class)->render($request, \Illuminate\Validation\ValidationException::withMessages(['x' => 'refused']));
        $this->assertSame(302, $response->getStatusCode());

        return $this->app['session.store']->get('_old_input', []);
    }

    public function test_no_secret_is_flashed_into_the_session_by_a_refused_save(): void
    {
        $posted = ['app_title' => 'kept'];
        foreach (array_merge(GatewaySecrets::KEYS, SettingsGuard::secretKeys()) as $key) {
            $posted[$key] = 'secret-' . $key;
        }
        $posted['PUSHER_SECRET'] = 'upper';

        $flashed = $this->flashedAfterAFailedSave($posted);

        $this->assertSame(['app_title' => 'kept'], $flashed, 'a secret was flashed into the session');
    }

    public function test_a_nested_secret_is_not_flashed_either(): void
    {
        $flashed = $this->flashedAfterAFailedSave([
            'plain' => 'visible',
            'settings' => ['pusher_secret' => 'SECRET3', 'app_title' => 'kept', 'deep' => ['pusher_secret' => 'Y', 'ok' => 1]],
        ]);

        $this->assertSame(['plain' => 'visible', 'settings' => ['app_title' => 'kept', 'deep' => ['ok' => 1]]], $flashed);
    }

    /** the engine credentials are each feature's own now: the base's saver no longer accepts the old config names at all */
    public function test_the_base_saver_no_longer_writes_the_old_stream_config_rows(): void
    {
        $names = ['utd_stream_server_secret', 'utd_stream_app_key', 'utd_stream_callback_secret', 'utd_stream_app_id', 'utd_stream_base_url'];
        \App\Models\Config::query()->whereIn('name', $names)->delete();

        $adminId = (int) DB::table('admin_users')->insertGetId([
            'email' => 'p2_' . uniqid(), 'password' => bcrypt('x'), 'name' => 'p2', 'type' => 'employee', 
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $permissionId = DB::table('admin_permissions')->where('slug', '*')->value('id')
            ?? DB::table('admin_permissions')->insertGetId(['name' => '*', 'slug' => '*', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_user_permissions')->insert(['user_id' => $adminId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
        \App\Models\Admin::flushAllCachedPermissions();
        $this->app['auth']->forgetGuards();
        $this->actingAs(\App\Models\Admin::findOrFail($adminId), 'admin');

        $request = \Illuminate\Http\Request::create('/admin/update-third-party-settings', 'POST', array_fill_keys($names, 'posted'));
        $this->app->instance('request', $request);
        try {
            app(\App\Http\Controllers\Api\V1\ConfigController::class)->updateThirdPartySettings($request);
        } catch (\Throwable $e) {
            // the redirect/toast tail is not what is under test
        }

        $this->assertSame(0, \App\Models\Config::query()->whereIn('name', $names)->count(), 'a stream credential was written to configs by the base saver');
    }

    public function test_the_base_secrets_stay_hidden_without_the_gateways_feature(): void
    {
        SettingsGuard::flush();

        $flashed = $this->flashedAfterAFailedSave(['app_title' => 'kept', 'pusher_secret' => 's']);

        $this->assertSame(['app_title' => 'kept'], $flashed);
    }

    public function test_the_unrouted_setting_controller_savers_are_gone(): void
    {
        $this->assertFalse(method_exists(SettingController::class, 'saveSettings'));
    }
}
