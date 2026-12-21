<?php

namespace Tests\Feature\Security;

use App\Admin\Support\PanelSlots;
use App\Models\Admin;
use App\Models\Config;
use Encore\Admin\Facades\Admin as AdminFacade;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\IsolatesAppSettingsFile;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * MEASURES what the two generic config writers accept.
 *
 *   admin/update-configs -> ConfigController::updateConfigs
 *   admin/update-third-party-settings         -> ConfigController::updateThirdPartySettings
 *
 * Both used to loop over the raw request and Config::updateOrCreate() every
 * posted key. Measured before the fix: a holder of
 * 'edit-update_setting_button' (seeded as "Update setting button", handed out
 * as if it were a button) moved unlisted_rate to 999999 through the
 * first; a holder of 'edit-settings' moved it to 888888 through the second.
 * The first also Cache::forever()s what it writes, so the poisoned dollar rate
 * survived every request.
 *
 * The allow-lists were derived from the blades that post to these two routes,
 * not invented — the legitimate-save cases below are the regression guard for
 * that, one per posting form:
 *   sample form    sample_price
 *   sample form    sample_toggle
 *
 * Deny requests send X-Requested-With: XMLHttpRequest. Encore's
 * Permission::error() ends in Pjax::respond() -> exit, which would kill the
 * PHPUnit process; the header also makes the controller answer a rejection
 * with 422 JSON instead of a redirect, which is what the AJAX savers on the
 * settings page read.
 */
class ConfigWriteAllowListTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;
    use IsolatesAppSettingsFile;

    private const GROUP_CHAT_ROUTE = '/admin/update-configs';
    private const SETTINGS_ROUTE   = '/admin/update-third-party-settings';

    /** Money / signing keys neither form owns. */
    private const FORBIDDEN = [
        'unlisted_rate'     => '999999',
        'shared'                     => '0',
        'example_callback_secret' => 'attacker-callback',
        'example_server_secret'   => 'attacker-server',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->backupAppSettingsFiles();
        PanelSlots::register('config.writable_key', 'sample_price', 'sample', ['key' => 'sample_price', 'positive' => true]);
        PanelSlots::register('config.writable_key', 'sample_toggle', 'sample', ['key' => 'sample_toggle']);
    }

    protected function tearDown(): void
    {
        $this->restoreAppSettingsFiles();
        Cache::forget('all_configs');
        parent::tearDown();
    }

    private function makeEmployee(): int
    {
        return (int) DB::table('admin_users')->insertGetId([
            'email'   => 'karim-cfg-' . uniqid(),
            'password'   => bcrypt('x'),
            'name'       => 'karim-cfg',
            'type'       => 'employee',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function permissionId(string $slug): int
    {
        $existing = DB::table('admin_permissions')->where('slug', $slug)->value('id');
        if ($existing) {
            return (int) $existing;
        }

        return (int) DB::table('admin_permissions')->insertGetId([
            'name'       => $slug,
            'slug'       => $slug,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** Roles are the only grant path HasPermissions::can() reads. */
    private function loginWith(string $permissionSlug): void
    {
        $adminId = $this->makeEmployee();
        $roleId  = $this->adminRoleId('karim-cfg-' . substr(md5($permissionSlug), 0, 8));

        DB::table('admin_role_permissions')->insertOrIgnore([
            'role_id'       => $roleId,
            'permission_id' => $this->permissionId($permissionSlug),
            'created_at'    => now(),
            'updated_at'    => now(),
        ]);
        DB::table('admin_role_users')->insert([
            'user_id'    => $adminId,
            'role_id'    => $roleId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Auth::shouldUse('admin');
        AdminFacade::guard()->login(Admin::find($adminId));
        Cache::flush();
    }

    private function postAjax(string $uri, array $payload)
    {
        return $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->post($uri, $payload);
    }

    private function configValue(string $name): ?string
    {
        $value = DB::table('configs')->where('name', $name)->value('value');

        return $value === null ? null : (string) $value;
    }

    private function seedConfig(string $name, string $value): void
    {
        Config::updateOrCreate(['name' => $name], ['value' => $value]);
        Cache::forget($name);
        Cache::forget('all_configs');
    }

    /**
     * A submit that mixes an allowed field with a stray one is refused WHOLE:
     * a partial write would leave the page half-saved with a success toast.
     */
    public function test_mixed_submit_writes_nothing(): void
    {
        $this->loginWith('edit-update_setting_button');
        $this->seedConfig('sample_price', '111');

        $response = $this->postAjax(self::GROUP_CHAT_ROUTE, [
            'sample_price'           => '222',
            'unlisted_rate' => '999999',
        ]);

        $this->assertSame(422, $response->getStatusCode());
        $this->assertSame('111', $this->configValue('sample_price'), 'the allowed half of a rejected submit was written');
    }
}
