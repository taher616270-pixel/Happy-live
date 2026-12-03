<?php

namespace Tests\Feature\Admin;

use App\Helpers\Common;
use App\Models\Admin;
use App\Models\Setting;
use App\Support\FirebaseServiceAccount;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The Firebase service account is configured per white-label client from the
 * admin panel: validated on save, stored encrypted, never shown
 * back, and testable with a validate_only send.
 */
class NotificationSettingsCredentialTest extends TestCase
{
    use ProvisionsAdminRbac;
    use DatabaseTransactions;

    private const KEY = FirebaseServiceAccount::SETTING_KEY;

    private const MARKER = 'UNIQUE-PRIVATE-KEY-BODY-219';

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('The admin panel needs the MySQL schema.');
        }

        config(['app.projectName' => '', 'firebase.credentials' => '', 'app.fileName' => 'no-such-firebase-credentials-219.json']);
        Setting::where('key', self::KEY)->delete();
        Common::forgetSettingCaches(self::KEY);
    }

    /** @return array<string, string> */
    private function account(array $overrides = []): array
    {
        return array_merge([
            'type' => 'service_account',
            'project_id' => 'panel-project-219',
            'private_key_id' => 'abcdef0123456789',
            'client_email' => 'firebase-adminsdk@panel-project-219.iam.gserviceaccount.com',
            'private_key' => str_repeat('-', 5) . 'BEGIN PRIVATE KEY' . str_repeat('-', 5) . "\n" . self::MARKER . "\n" . str_repeat('-', 5) . 'END PRIVATE KEY' . str_repeat('-', 5) . "\n",
        ], $overrides);
    }

    private function loginAsAdmin(bool $withPermission = true): void
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'qa-fcm-' . uniqid(),
            'password' => bcrypt('x'),
            'name' => 'QA-FCM',
            'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        if ($withPermission) {
            $roleId = $this->adminRoleId('administrator');
            DB::table('admin_role_users')->insert([
                'role_id' => $roleId, 'user_id' => $adminId,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $permissionId = DB::table('admin_permissions')->insertGetId([
                'name' => 'All permission ' . uniqid(), 'slug' => '*-' . uniqid(),
                'http_method' => '', 'http_path' => '*',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('admin_role_permissions')->insert([
                'role_id' => $roleId, 'permission_id' => $permissionId,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $this->actingAs(Admin::find($adminId), 'admin');
    }

    public function test_a_valid_json_is_stored_encrypted_and_derives_the_project(): void
    {
        Setting::updateOrCreate(['key' => 'firebase_project_name'], ['value' => 'Example Live']);
        $this->loginAsAdmin();

        $this->post(admin_url('notification-settings/save'), [self::KEY => json_encode($this->account())])->assertRedirect();

        $stored = (string) DB::table('settings')->where('key', self::KEY)->value('value');
        $this->assertStringNotContainsString(self::MARKER, $stored);
        $this->assertStringNotContainsString('panel-project-219', $stored);
        $this->assertSame($this->account(), json_decode(Crypt::decryptString($stored), true));
        $this->assertSame('panel-project-219', \App\Services\Notifications\FirebaseNotificationService::firebaseProjectId());
        // Retired field: its data is left alone, it just no longer matters.
        $this->assertSame('Example Live', DB::table('settings')->where('key', 'firebase_project_name')->value('value'));
    }

}
