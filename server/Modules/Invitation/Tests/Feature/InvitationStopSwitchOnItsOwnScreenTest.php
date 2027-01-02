<?php

declare(strict_types=1);

namespace Modules\Invitation\Tests\Feature;

use App\Models\Admin as AdminAccount;
use App\Models\AppFeature;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Owner 2026-10-22: "close the invitation code for all" (setting stop_invite_code) left the base's user-settings screen and is the
 * invitation feature's own switch, on the invitation settings page. Same URL, same key, same platform-admin-only write.
 */
final class InvitationStopSwitchOnItsOwnScreenTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    /** the second reader of the switch is storage/app/settings.json, a file the database rollback does not undo */
    private mixed $jsonBefore = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->jsonBefore = settings()->get('stop_invite_code');
    }

    protected function tearDown(): void
    {
        $this->jsonBefore === null ? settings()->remove('stop_invite_code') : settings()->set('stop_invite_code', $this->jsonBefore);
        parent::tearDown();
    }

    private function setSwitch(?string $value): void
    {
        settings()->remove('stop_invite_code');
        DB::table('settings')->where('key', 'stop_invite_code')->delete();
        if ($value !== null) {
            DB::table('settings')->insert(['key' => 'stop_invite_code', 'value' => $value, 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->forgetSwitch();
    }

    private function forgetSwitch(): void
    {
        Cache::forget(SettingsService::settingCacheKey('stop_invite_code'));
        Cache::forget('stop_invite_code');
        Cache::forget('settings.stop_invite_code');
        Cache::forget('all_settings');
    }

    private function stored(): ?string
    {
        $v = DB::table('settings')->where('key', 'stop_invite_code')->value('value');

        return $v === null ? null : (string) $v;
    }

    private function openFeature(): void
    {
        AppFeature::query()->updateOrCreate(['slug' => 'invite_code'], ['name' => 'invite_code', 'status' => 1]);
        Cache::forget('app_feature_status_invite_code');
    }

    private function actAs(bool $platformAdmin): void
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'heba-stop-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'H', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        if ($platformAdmin) {
            $roleId = $this->adminRoleId('administrator');
        } else {
            $roleId = DB::table('admin_roles')->insertGetId(['name' => 'Settings only', 'slug' => 'heba-settings-' . uniqid(), 'created_at' => now(), 'updated_at' => now()]);
            // a server that has the feature installed already has this permission (its slug is unique): the role takes that one
            $permissionId = DB::table('admin_permissions')->where('slug', 'browse-invitation-code-setting')->value('id') ?? DB::table('admin_permissions')->insertGetId([
                'name' => 'Invitation settings ' . uniqid(), 'slug' => 'browse-invitation-code-setting', 'http_method' => '', 'http_path' => '/invitation-code/settings*',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(AdminAccount::find($adminId), 'admin');
    }

    public function test_the_post_is_the_invitation_screens_and_a_platform_admin_flips_the_stored_key(): void
    {
        $route = collect(Route::getRoutes()->getRoutes())->first(fn ($r) => $r->uri() === 'admin/send-request-invite-code' && in_array('POST', $r->methods(), true));
        $this->assertNotNull($route, 'the URL is still served');
        $this->assertSame('\\Modules\\Invitation\\Admin\\Controllers\\InvitationSettingsController@closeInvitations', $route->getActionName());

        $this->openFeature();
        $this->actAs(true);

        $this->setSwitch('0');
        $this->post('/admin/send-request-invite-code', ['stop_invite_code' => 'true'])->assertOk();
        $this->assertSame('1', (string) settings()->get('stop_invite_code'), 'closed for all');
        $this->forgetSwitch();
        $this->assertTrue(\App\Helpers\Common::stopSwitch('stop_invite_code'), 'the money paths read it closed');

        $this->post('/admin/send-request-invite-code', ['stop_invite_code' => 'false'])->assertOk();
        $this->assertSame('0', (string) settings()->get('stop_invite_code'), 'open again');
        $this->forgetSwitch();
        $this->assertFalse(\App\Helpers\Common::stopSwitch('stop_invite_code'));
    }

    public function test_an_admin_without_the_platform_grant_cannot_flip_it_and_the_screen_does_not_offer_it(): void
    {
        $this->openFeature();
        $this->setSwitch('0');
        $this->actAs(false);

        // called directly: the admin.rbac middleware answers a refusal with exit() inside Pjax, which would end the test run
        $controller = app(\Modules\Invitation\Admin\Controllers\InvitationSettingsController::class);
        try {
            $controller->closeInvitations(\Illuminate\Http\Request::create('/admin/send-request-invite-code', 'POST', ['stop_invite_code' => 'true']));
            $this->fail('a non-platform admin flipped the switch');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $this->assertNull(settings()->get('stop_invite_code'), 'the key is untouched');

        $this->withViewErrors([]);
        $page = $controller->index(app(\Encore\Admin\Layout\Content::class));
        $this->assertStringNotContainsString('stopInviteCode', $page->render(), 'the screen does not offer it');
    }

    public function test_the_settings_page_draws_the_switch_as_the_key_says_and_a_missing_key_reads_closed(): void
    {
        $this->openFeature();
        $this->actAs(true);

        foreach ([['1', true], ['0', false], [null, true]] as [$value, $checked]) {
            $this->setSwitch($value);
            $html = preg_replace('/\s+/', ' ', (string) $this->get('/admin/invitation-code/settings')->getContent()) ?? '';
            $this->assertSame(1, substr_count($html, 'id="stopInviteCode"'), 'drawn once');
            // the kit's switch is `<input type="checkbox" id="stopInviteCode" checked role="switch" aria-checked="true">`: the attribute is looked for
            // inside the input (a space before it, so aria-checked is not it), not at the end of it
            preg_match('/<input[^>]*id="stopInviteCode"[^>]*>/', $html, $input);
            $this->assertSame($checked, (bool) preg_match('/\schecked[\s>=]/', $input[0] ?? ''), 'value ' . var_export($value, true));
        }
    }

    public function test_the_base_no_longer_carries_the_switch(): void
    {
        $root = dirname(__DIR__, 4);
        foreach (['app/Admin/Controllers/UserController.php', 'Modules/AgencyApp/Http/Controllers/Admin/Concerns/SharedUserListScreen.php', 'config/portal_screens.php'] as $file) {
            $text = (string) file_get_contents("{$root}/{$file}");
            $this->assertDoesNotMatchRegularExpression('/request_invite_code|stop_invite_code|stopInviteCode|send-request-invite-code/', $text, "{$file} still carries the invitation switch");
        }
        $this->assertFalse(method_exists(\App\Admin\Controllers\UserController::class, 'request_invite_code'));
        $this->assertFalse(\Illuminate\Support\Facades\Lang::has('dashboard.closeCose', 'en'), 'the label moved to invitation.stop_for_all');
    }

    public function test_the_feature_seeds_the_key_open_only_on_a_fresh_install_and_only_when_it_is_missing(): void
    {
        $first = '2023_12_11_142645_create_user_code_invitations_table';
        $migration = require dirname(__DIR__, 4) . '/Modules/Invitation/Database/Migrations/2026_10_22_100000_seed_the_stop_invite_code_switch.php';

        // a server that already had the invitation: an absent key has been stopping it, and stays that way
        DB::table('migrations')->where('migration', $first)->update(['batch' => 1]);
        DB::table('migrations')->insert(['migration' => 'heba_later_batch_' . uniqid(), 'batch' => (int) DB::table('migrations')->max('batch') + 1]);
        $this->setSwitch(null);
        $migration->up();
        $this->assertNull($this->stored(), 'an old server is not reopened silently');

        // a fresh install: the tables came in this batch
        DB::table('migrations')->where('migration', $first)->update(['batch' => (int) DB::table('migrations')->max('batch')]);
        $migration->up();
        $this->assertSame('0', $this->stored(), 'a fresh install opens with invitations on, not silently stopped');

        $this->setSwitch('1');
        $migration->up();
        $this->assertSame('1', $this->stored(), 'a closed switch is never reopened');
    }
}
