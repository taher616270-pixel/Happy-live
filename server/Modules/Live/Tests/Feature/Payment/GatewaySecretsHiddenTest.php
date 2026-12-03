<?php

namespace Modules\Live\Tests\Feature\Payment;

use Modules\PaymentGateways\Entities\PaymentCoin;
use App\Models\Setting;
use Modules\PaymentGateways\Support\GatewaySecrets;
use App\Services\SettingsService;
use App\Support\SettingsGuard;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * #667: no payment-gateway secret reaches the panel HTML, a blank box never wipes a
 * stored secret, and a new value is applied. Values are throwaway fixtures.
 */
class GatewaySecretsHiddenTest extends RegressionTestCase
{
    use \Modules\Live\Tests\Support\RequiresFeatures;

    /** @var list<string> */
    protected array $needsFeatures = ['PaymentGateways'];

    /** gateway type => partial name is resolved by payment_credential.blade.php */
    private const TYPES = ['strip', 'paypal', 'cash_free', 'opay', 'paytabs', 'sky_pay', 'codapay', 'zinipay', 'google_pay', 'apple_pay', 'nowpayments'];

    /** the gateways' own secrets plus the base's (stream, twilio, youtube): every box on the page must hide all of them */
    private function allSecrets(): array
    {
        return array_merge(GatewaySecrets::KEYS, SettingsGuard::secretKeys());
    }

    private function sentinel(string $key): string
    {
        return 'FIXTURE-667-' . strtoupper(substr(md5($key), 0, 12));
    }

    private function render(): string
    {
        $settings = [];
        foreach ($this->allSecrets() as $key) {
            $settings[$key] = $this->sentinel($key);
        }

        // the keys are on the edit form of each gateway: the fields each add-on puts in the 'payment_gateways.edit_form' slot
        // the real page (edit/gateway_settings.blade.php) hands each form its settings and its gateway row; a form that reads the row (the Google Play
        // one builds its packages link from it) is rendered with a real row too, so no form falls out of this guard by throwing on a missing variable
        $html = '';
        $slots = \App\Admin\Support\PanelSlots::all('payment_gateways.edit_form');
        $this->assertNotEmpty($slots, 'the gateways put their forms in the edit_form slot');
        $row = PaymentCoin::create(['type' => 'paypal', 'package_type' => 'user', 'title' => 'fixture-667', 'status' => 0]);
        foreach ($slots as $slot) {
            $html .= view($slot['view'], ['settings' => $settings, 'row' => $row])->render();
        }

        return $html;
    }

    public function test_no_gateway_secret_value_is_in_the_payment_page_html(): void
    {
        $html = $this->render();

        foreach ($this->allSecrets() as $key) {
            $this->assertFalse(str_contains($html, $this->sentinel($key)), "secret [{$key}] is echoed into the page");
        }
    }

    public function test_every_listed_secret_that_has_a_box_is_a_password_input_without_required(): void
    {
        $html = $this->render();
        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8"?>' . $html);
        $xp = new \DOMXPath($dom);

        $seen = 0;
        foreach ($this->allSecrets() as $key) {
            $nodes = $xp->query('//input[@name="' . $key . '"]');
            foreach ($nodes as $n) {
                $seen++;
                $this->assertSame('password', $n->getAttribute('type'), "[{$key}] must be type=password");
                $this->assertSame('', $n->getAttribute('value'), "[{$key}] must have an empty value");
                $this->assertFalse($n->hasAttribute('required'), "[{$key}] must not be required (blank = unchanged)");
            }
        }

        $this->assertGreaterThanOrEqual(8, $seen, 'the partials render the secret boxes');
    }

    public function test_blank_save_of_a_gateway_secret_changes_nothing_and_a_new_value_applies(): void
    {
        foreach ($this->allSecrets() as $key) {
            Setting::updateOrCreate(['key' => $key], ['value' => 'OLD-' . $key]);
        }
        Cache::flush();

        $svc = new SettingsService();
        foreach ($this->allSecrets() as $key) {
            foreach (['', '   ', null] as $blank) {
                $svc->set($key, $blank);
            }
            $this->assertSame('OLD-' . $key, DB::table('settings')->where('key', $key)->value('value'), "blank wiped [{$key}]");
        }

        $svc->set('paypal_client_secret', 'NEW-667');
        $this->assertSame('NEW-667', DB::table('settings')->where('key', 'paypal_client_secret')->value('value'));
    }

    public function test_blank_write_to_a_non_secret_setting_is_still_written(): void
    {
        (new SettingsService())->set('paypal_currency', 'USD');
        (new SettingsService())->set('paypal_currency', '');

        $this->assertSame('', DB::table('settings')->where('key', 'paypal_currency')->value('value'));
    }

    public function test_panel_form_post_with_empty_secret_boxes_keeps_stored_secrets(): void
    {
        Setting::updateOrCreate(['key' => 'opay_secret_key'], ['value' => 'OLD-OPAY']);
        $post = ['opay_secret_key' => '', 'opay_currency' => 'EGP', 'current_tab' => ''];

        $this->loginAsPanelAdmin();
        (new \App\Http\Controllers\SettingsController())->update(\Illuminate\Http\Request::create('/app-settings/update', 'POST', $post));

        $this->assertSame('OLD-OPAY', DB::table('settings')->where('key', 'opay_secret_key')->value('value'));
        $this->assertSame('EGP', DB::table('settings')->where('key', 'opay_currency')->value('value'));
    }

    /**
     * #667 guard: every settings box whose name looks like a secret goes through
     * <x-panel.secret-input> and is listed in GatewaySecrets::KEYS, so a new secret box
     * cannot ship echoing its value or wiping it on a blank save.
     */
    public function test_every_secret_looking_settings_input_is_a_listed_secret_input(): void
    {
        $exempt = [
            // TODO #644: Stripe partial is Mokalled's file; drop these two once his patch moves it to x-panel.secret-input.
            'stripe_secret_key' => '#644',
            'stripe_webhook_secret' => '#644',
            // Firebase web/app API keys are public client identifiers by design (shipped in every app build).
            'firebase_web_api_key' => 'public by design',
            'firebase_app_android_api_key' => 'public by design',
            'firebase_app_ios_api_key' => 'public by design',
            'firebase_app_web_api_key' => 'public by design',
            // game.blade app_key is a game-provider column saved by its own controller, not a settings-table key.
            'app_key' => 'game provider column',
            // the Pusher app key is the public identifier every client connects with (the secret and the encryption key beside it are password boxes).
            'pusher_key' => 'public by design',
            // a duration in seconds ('token' is in its name, the value is not a credential).
            'firebase_token_max_age' => 'a duration, not a secret',
        ];

        // the fields of each gateway are on its edit form, from its add-on (Modules/Payment*/Resources/views/gateway_form); the rest of the settings from the base
        $roots = array_merge([resource_path('views/admin/settings')], array_merge(glob(base_path('Modules/*/Resources/views/admin/settings'), GLOB_ONLYDIR) ?: [], glob(base_path('Modules/*/Resources/views/settings'), GLOB_ONLYDIR) ?: [], glob(base_path('Modules/Payment*/Resources/views/gateway_form'), GLOB_ONLYDIR) ?: []));
        $files = [];
        foreach ($roots as $root) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $found) {
                $files[] = $found;
            }
        }
        $problems = [];
        $checked = 0;

        foreach ($files as $file) {
            if (! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }
            $src = file_get_contents($file->getPathname());
            preg_match_all('/<(input|x-panel\.secret-input)(?:[^>]|->)*?\sname="([^"{]+)"/s', $src, $m, PREG_SET_ORDER);
            foreach ($m as [$tag, $kind, $name]) {
                $n = strtolower($name);
                $looksSecret = (str_contains($n, 'secret') || str_ends_with($n, '_key') || str_contains($n, 'token'))
                    && ! str_ends_with($n, '_public_key') && ! str_ends_with($n, '_id') && ! str_contains($n, 'client_id');
                if (! $looksSecret || isset($exempt[$n])) {
                    continue;
                }
                $checked++;
                $where = str_replace(base_path() . DIRECTORY_SEPARATOR, '', $file->getPathname()) . " [{$name}]";
                // a feature that owns its secrets registers a SecretSettingsRule for them (the Live engine does): the guard then keeps a
                // blank box from wiping the stored value, and the box must be a bare password input that never carries the value
                $featureOwned = class_exists(\Modules\Live\Services\LiveStreamSettings::class)
                    && in_array($n, \Modules\Live\Services\LiveStreamSettings::SECRETS, true)
                    && SettingsGuard::ownsKey(\Modules\Live\Services\LiveStreamSettings::settingKey($n))
                    && SettingsGuard::keepsStoredOnBlank(\Modules\Live\Services\LiveStreamSettings::settingKey($n), '');
                if (! GatewaySecrets::isSecret($n) && ! in_array($n, SettingsGuard::secretKeys(), true) && ! $featureOwned) {
                    $problems[] = "{$where}: not in GatewaySecrets::KEYS or SettingsGuard::secretKeys(), nor owned by a feature's secret rule";
                }
                if ($kind !== 'x-panel.secret-input') {
                    $start = strpos($src, 'name="' . $name . '"');
                    $tagStart = strrpos(substr($src, 0, $start), '<');
                    $tagText = substr($src, $tagStart, strpos($src, '>', $start) - $tagStart);
                    if (! $featureOwned) {
                        $problems[] = "{$where}: not rendered through x-panel.secret-input";
                    } elseif (! str_contains($tagText, 'type="password"') || preg_match('/\svalue=|\srequired\b/', $tagText) === 1) {
                        $problems[] = "{$where}: a feature-owned secret box must be type=password with no value and not required";
                    }
                }
            }
        }

        $this->assertGreaterThanOrEqual(10, $checked, 'the scan finds the secret boxes');
        $this->assertSame([], $problems, implode(PHP_EOL, $problems));
    }

    /** the Live engine's own secrets: the page never prints a stored value (only "Saved - leave blank to keep"), and a blank save keeps it */
    public function test_the_live_engine_page_never_prints_a_stored_secret_and_a_blank_save_keeps_it(): void
    {
        if (! class_exists(\Modules\Live\Services\LiveStreamSettings::class)) {
            $this->markTestSkipped('the Live feature is not on this tree');
        }
        $keys = \Modules\Live\Services\LiveStreamSettings::SECRETS;
        $sentinel = fn (string $k): string => 'FIXTURE-LIVE-' . strtoupper(substr(md5($k), 0, 12));
        foreach ($keys as $k) {
            Setting::updateOrCreate(['key' => \Modules\Live\Services\LiveStreamSettings::settingKey($k)], ['value' => $sentinel($k)]);
        }
        Cache::flush();

        $html = view('live::settings.utd_stream')->render();

        foreach ($keys as $k) {
            $this->assertFalse(str_contains($html, $sentinel($k)), "the stored [{$k}] is echoed into the Live engine page");
            $this->assertStringContainsString('name="' . $k . '"', $html);
        }
        $this->assertStringContainsString('Saved - leave blank to keep', $html);

        $svc = new SettingsService();
        foreach ($keys as $k) {
            $svc->set(\Modules\Live\Services\LiveStreamSettings::settingKey($k), '');
            $this->assertSame($sentinel($k), DB::table('settings')->where('key', \Modules\Live\Services\LiveStreamSettings::settingKey($k))->value('value'), "a blank save wiped [{$k}]");
        }
    }

    private function loginAsPanelAdmin(): void
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'qa-667-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA-667',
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
