<?php

namespace Modules\Chat\Tests\Feature;

use App\Models\Admin;
use App\Models\Config;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Modules\Chat\Tests\Support\OpensChatSwitches;
use Nwidart\Modules\Facades\Module;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

final class AdminContactSettingsTest extends TestCase
{
    use DatabaseTransactions;
    use OpensChatSwitches;
    use ProvisionsAdminRbac;

    private const SAVE = '/admin/chat-limits/admin-contact';

    protected function setUp(): void
    {
        parent::setUp();
        $this->customerServiceInstalled(true);
        $this->openChatSwitches();
        Storage::fake('public');
        config(['filesystems.default' => 'public']);
    }

    private function customerServiceInstalled(bool $installed, ?bool $enabled = null): void
    {
        if (! isset($this->customerService)) {
            Module::partialMock()->shouldReceive('has')->with('CustomerService')->andReturnUsing(fn () => $this->customerService);
            Module::partialMock()->shouldReceive('isEnabled')->with('CustomerService')->andReturnUsing(fn () => $this->customerServiceEnabled);
        }
        $this->customerService = $installed;
        $this->customerServiceEnabled = $enabled ?? $installed;
    }

    private bool $customerService;

    private bool $customerServiceEnabled;

    private const CONTACT_FORM = 'admin/chat-limits/admin-contact';

    private function settingsPage(string $query = ''): string
    {
        $response = $this->actingAs($this->editor(), 'admin')->get('/admin/chat-limits' . $query);
        $response->assertOk();

        return $response->getContent();
    }

    private function adminWith(array $permissions): Admin
    {
        $tag = 'qa-contact-' . uniqid();
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => $tag, 'password' => bcrypt('x'), 'name' => $tag, 'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId($tag, ['name' => $tag]);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($permissions as $slug) {
            $id = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?: DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'http_method' => '', 'http_path' => '', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        }

        return Admin::find($adminId);
    }

    private function editor(): Admin
    {
        return $this->adminWith(['browse-updates_group_chat', 'create-updates_group_chat', 'edit-updates_group_chat']);
    }

    private function save(Admin $admin, array $data)
    {
        return $this->actingAs($admin, 'admin')->post(self::SAVE, $data);
    }

    private function value(string $name): ?string
    {
        return Config::where('name', $name)->value('value');
    }

    public function test_the_name_and_a_picture_are_saved_and_the_picture_is_a_stored_file(): void
    {
        $this->save($this->editor(), [
            'contact_name' => '  Meow Support  ',
            'contact_image' => UploadedFile::fake()->image('a.png', 64, 64),
        ])->assertRedirect();

        $this->assertSame('Meow Support', $this->value('chat_admin_contact_name'));
        $path = $this->value('chat_admin_contact_image_path');
        $this->assertStringStartsWith('chat-admin-contact/', $path);
        Storage::disk('public')->assertExists($path);
        $this->assertStringEndsWith($path, (string) $this->value('chat_admin_contact_image'));
    }

    public function test_a_replaced_picture_deletes_the_old_file_and_remove_clears_both(): void
    {
        $admin = $this->editor();
        $this->save($admin, ['contact_image' => UploadedFile::fake()->image('a.png')]);
        $first = $this->value('chat_admin_contact_image_path');

        $this->save($admin, ['contact_image' => UploadedFile::fake()->image('b.jpg')]);
        $second = $this->value('chat_admin_contact_image_path');
        $this->assertNotSame($first, $second);
        Storage::disk('public')->assertMissing($first);
        Storage::disk('public')->assertExists($second);

        $this->save($admin, ['remove_image' => '1']);
        $this->assertSame('', $this->value('chat_admin_contact_image'));
        Storage::disk('public')->assertMissing($second);
    }

    public function test_a_file_that_is_not_a_picture_is_refused_whatever_its_name(): void
    {
        $tmp = tempnam(sys_get_temp_dir(), 'contact');
        file_put_contents($tmp, '<?php echo 1;');

        $this->save($this->editor(), [
            'contact_name' => 'Kept out',
            'contact_image' => new UploadedFile($tmp, 'a.png', null, null, true),
        ]);
        @unlink($tmp);

        $this->assertNull($this->value('chat_admin_contact_image_path'));
        $this->assertNull($this->value('chat_admin_contact_name'), 'a refused submit stores nothing');
    }

    public function test_a_role_that_cannot_edit_the_chat_settings_is_refused(): void
    {
        $viewer = $this->adminWith(['browse-updates_group_chat']);

        $this->save($viewer, ['contact_name' => 'Nope'])->assertForbidden();
        $this->assertNull($this->value('chat_admin_contact_name'));
    }

    public function test_the_app_reads_the_name_and_picture_through_config_keys_values(): void
    {
        Config::updateOrCreate(['name' => 'chat_admin_contact_name'], ['value' => 'Meow Support']);
        Config::updateOrCreate(['name' => 'chat_admin_contact_image'], ['value' => 'https://cdn.example/a.png']);
        Config::updateOrCreate(['name' => 'chat_admin_contact_image_path'], ['value' => 'chat-admin-contact/a.png']);
        Cache::forget('all_configs');
        Sanctum::actingAs(User::factory()->create());

        $data = $this->postJson('/api/config/keys-values', [
            'keys' => ['chat_admin_contact_name', 'chat_admin_contact_image', 'chat_admin_contact_image_path'],
        ])->assertOk()->json('data');

        $this->assertSame('Meow Support', $data['chat_admin_contact_name']);
        $this->assertSame('https://cdn.example/a.png', $data['chat_admin_contact_image']);
        $this->assertArrayNotHasKey('chat_admin_contact_image_path', $data);
    }

    public function test_without_the_customer_service_the_chat_has_no_administration_contact_to_save_or_publish(): void
    {
        Config::updateOrCreate(['name' => 'chat_admin_contact_name'], ['value' => 'Meow Support']);
        Cache::forget('all_configs');
        $this->customerServiceInstalled(false);

        $this->save($this->editor(), ['contact_name' => 'Nope']);
        $this->assertSame('Meow Support', $this->value('chat_admin_contact_name'), 'nothing is stored');

        Sanctum::actingAs(User::factory()->create());
        $data = $this->postJson('/api/config/keys-values', ['keys' => ['chat_admin_contact_name']])->assertOk()->json('data');
        $this->assertArrayNotHasKey('chat_admin_contact_name', (array) $data);
    }

    public function test_the_settings_page_draws_the_administration_contact_form_only_with_the_customer_service(): void
    {
        $this->assertStringContainsString(self::CONTACT_FORM, $this->settingsPage('?tab=contact'), 'control: the form is there with the add-on (its own tab)');

        $this->customerServiceInstalled(false);
        $page = $this->settingsPage();
        $this->assertStringNotContainsString(self::CONTACT_FORM, $this->settingsPage('?tab=contact'), 'without the add-on the tab is not there and ?tab=contact opens the first tab');
        $this->assertStringNotContainsString('tab=contact', $page, 'no tab strip entry either');
        $this->assertStringContainsString('max_message', $page, 'the chat settings themselves stay');
    }

}
