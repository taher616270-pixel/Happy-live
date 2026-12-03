<?php

declare(strict_types=1);

namespace Modules\SwitchAccount\Tests\Feature;

use App\Models\Admin as AdminAccount;
use App\Models\AppFeature;
use App\Models\Setting;
use App\Support\DeviceIds;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The page of the setting `register_account` ("accounts per device") belongs to account switching; the setting, its key, its value
 * and the guard that reads it stay the base's.
 */
final class AccountLimitScreenTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private const URI = '/admin/account-switch/settings';

    private function actAsAdministrator(): void
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'zein-limit-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'Z', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('administrator');
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(AdminAccount::find($adminId), 'admin');
    }

    private function switchTo(int $status): void
    {
        AppFeature::query()->updateOrCreate(['slug' => 'account_switch'], ['name' => 'account_switch', 'status' => $status]);
        Cache::forget('app_feature_status_account_switch');
    }

    private function stored(): ?string
    {
        $v = Setting::query()->where('key', DeviceIds::LIMIT_SETTING)->value('value');

        return $v === null ? null : (string) $v;
    }

    public function test_the_page_shows_the_stored_limit_and_saves_a_new_one_under_the_same_key(): void
    {
        $this->actAsAdministrator();
        $this->switchTo(1);
        Setting::query()->updateOrCreate(['key' => DeviceIds::LIMIT_SETTING], ['value' => '4']);

        $page = $this->get(self::URI);
        $this->assertSame(200, $page->getStatusCode());
        $this->assertStringContainsString('name="register_account"', $page->getContent());
        $this->assertStringContainsString('value="4"', $page->getContent());

        $this->post(self::URI, ['register_account' => '2']);

        $this->assertSame('2', $this->stored());
        $this->assertSame(2, DeviceIds::accountsPerDeviceLimit(), 'the base guard reads the value the page wrote');
    }

    public function test_a_value_that_is_not_a_count_of_accounts_is_not_saved(): void
    {
        $this->actAsAdministrator();
        $this->switchTo(1);
        Setting::query()->updateOrCreate(['key' => DeviceIds::LIMIT_SETTING], ['value' => '3']);

        foreach (['0', '-1', 'abc', '3.5', '', '1001'] as $bad) {
            $this->post(self::URI, ['register_account' => $bad]);
            $this->assertSame('3', $this->stored(), "'{$bad}' must not be stored");
        }
    }

    public function test_the_page_is_closed_with_the_feature_but_the_limit_still_holds(): void
    {
        $this->actAsAdministrator();
        Setting::query()->updateOrCreate(['key' => DeviceIds::LIMIT_SETTING], ['value' => '5']);
        $this->switchTo(0);

        $this->assertSame(403, $this->get(self::URI)->getStatusCode());
        $this->assertSame(403, $this->post(self::URI, ['register_account' => '9'])->getStatusCode());
        $this->assertSame('5', $this->stored());
        $this->assertSame(5, DeviceIds::accountsPerDeviceLimit(), 'the guard is the base\'s: it keeps the stored value');
    }

    public function test_the_base_users_settings_page_no_longer_draws_the_field(): void
    {
        $this->assertFileDoesNotExist(resource_path('views/admin/grid/users/userChargeViewNew.blade.php'));
    }
}
