<?php

declare(strict_types=1);

namespace Tests\Feature\Settings;

use App\Models\Admin;
use Encore\Admin\Facades\Admin as AdminFacade;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\IsolatesAppSettingsFile;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Settings > App Updates. The app answers a forced update with a dialog nobody can close (no back, no tap outside) whose one button opens the platform's
 * Store URL; with the URL empty the button does nothing, so a forced update with no URL locks every user below the minimum inside the app. The owner-bar
 * audit threw that out ("a setup mistake the owner will not meet"), but the panel let anyone make it with one switch. The switch now refuses to turn on
 * for a platform that has no Store URL (the one typed on the same card counts), and says why.
 */
class ForceUpdateNeedsAStoreUrlTest extends TestCase
{
    use DatabaseTransactions;
    use IsolatesAppSettingsFile;
    use ProvisionsAdminRbac;

    private const STORE = 'https://play.google.com/store/apps/details?id=com.example.app';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->backupAppSettingsFiles(json_encode(['android_min_version' => 100, 'ios_min_version' => 100, 'huawei_min_version' => 100]));

        $id = (int) DB::table('admin_users')->insertGetId(['email' => 'qa-force-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'qa force', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        $roleId = $this->adminRoleId('qa-force-' . $id);
        DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => (int) DB::table('admin_permissions')->where('slug', 'edit-updates')->value('id'), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_users')->insert(['user_id' => $id, 'role_id' => $roleId, 'created_at' => now(), 'updated_at' => now()]);
        Auth::shouldUse('admin');
        AdminFacade::guard()->login(Admin::findOrFail($id));
    }

    protected function tearDown(): void
    {
        $this->restoreAppSettingsFiles();
        parent::tearDown();
    }

    /** @return array<string,array{0:string,1:string}> route => platform key */
    public static function platforms(): array
    {
        return ['android' => ['admin/android-setting', 'android'], 'ios' => ['admin/ios-setting', 'ios'], 'huawei' => ['admin/huawi-setting', 'huawei']];
    }

    private function noLink(string $os): void
    {
        DB::table('settings')->where('key', $os . '_link')->delete();
        Cache::flush();
    }

    private function save(string $route, array $payload)
    {
        return $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->post($route, $payload);
    }

    #[DataProvider('platforms')]
    public function test_the_switch_does_not_turn_on_while_the_platform_has_no_store_url(string $route, string $os): void
    {
        $this->noLink($os);

        $this->save($route, [$os . '_min_version' => '', $os . '_update_required' => 1, $os . '_link' => ''])->assertRedirect();

        $this->assertNotSame(1, (int) settings()->get($os . '_update_required'), 'a forced update with nowhere to send the user');
        $this->assertTrue(session()->has('toastr'), 'the administrator is told why');
    }

    #[DataProvider('platforms')]
    public function test_the_url_typed_on_the_same_card_counts(string $route, string $os): void
    {
        $this->noLink($os);

        $this->save($route, [$os . '_update_required' => 1, $os . '_link' => self::STORE])->assertRedirect();

        $this->assertSame(1, (int) settings()->get($os . '_update_required'));
        $this->assertSame(self::STORE, (string) (new \App\Services\SettingsService())->get($os . '_link'));
    }

    #[DataProvider('platforms')]
    public function test_a_url_saved_before_counts_and_switching_off_is_never_refused(string $route, string $os): void
    {
        $this->noLink($os);
        $this->save($route, [$os . '_link' => self::STORE]);
        $this->save($route, [$os . '_update_required' => 1]);
        $this->assertSame(1, (int) settings()->get($os . '_update_required'));

        $this->noLink($os);
        session()->forget('toastr');
        $this->save($route, [$os . '_update_required' => 0]);
        $this->assertFalse(session()->has('toastr'), 'switching off is not a refusal: nothing to say');
        $this->assertSame(0, (int) settings()->get($os . '_update_required'), 'off is off, with or without a URL');
    }

    public function test_the_older_all_platforms_route_obeys_the_same_rule(): void
    {
        foreach (['android', 'ios', 'huawei'] as $os) {
            $this->noLink($os);
        }

        $this->save('admin/postAddSitin', ['android_update_required' => 1, 'ios_update_required' => 1, 'huawei_update_required' => 1]);

        foreach (['android', 'ios', 'huawei'] as $os) {
            $this->assertSame(0, (int) settings()->get($os . '_update_required'), $os);
        }
    }

    public function test_the_refusal_is_said_in_arabic_too(): void
    {
        app()->setLocale('ar');
        $this->assertNotSame('Add the Store URL of this platform first: a forced update needs a place to send the user.', __('Add the Store URL of this platform first: a forced update needs a place to send the user.'));
    }
}
