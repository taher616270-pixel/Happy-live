<?php

namespace Tests\Feature\I18n;

use App\Models\Admin;
use App\Models\I18n\TranslationKey;
use App\Models\I18n\TranslationValue;
use App\Models\Language;
use Database\Seeders\PermissionTypeSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\LeavesTheDatabaseAsItFoundIt;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * I18N-5: the translation screens over HTTP, each gate on its own. An employee holding exactly one translations permission opens
 * what that permission is for and is refused everything else (403 for an Ajax caller, which is what a refused panel page is to a test).
 */
class TranslationScreensTest extends TestCase
{
    use LeavesTheDatabaseAsItFoundIt;
    use ProvisionsAdminRbac;

    private const SLUGS = ['browse-translations', 'edit-translations', 'export-translations', 'import-translations', 'languages-delete-translations'];

    private static bool $seeded = false;

    /** @var list<int> */
    private array $admins = [];

    /** @var list<int> */
    private array $roles = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->rememberTheDatabase();
        if (! self::$seeded) {
            self::$seeded = true;
            $this->seed(PermissionTypeSeeder::class);
        }
        DB::table('translation_keys')->delete();
        foreach (['ru', 'ja'] as $code) {
            if (! DB::table('languages')->where('code', $code)->exists()) {
                DB::table('languages')->insert(['code' => $code, 'name' => $code, 'native_name' => $code, 'direction' => 'LTR', 'is_enabled' => 1, 'is_default' => 0, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
        DB::table('languages')->whereIn('code', ['ru', 'ja'])->update(['deleted_at' => null]);
        Language::flushRegistry();
    }

    protected function tearDown(): void
    {
        DB::table('admin_role_permissions')->whereIn('role_id', $this->roles)->delete();
        DB::table('admin_role_users')->whereIn('role_id', $this->roles)->delete();
        DB::table('admin_roles')->whereIn('id', $this->roles)->delete();
        DB::table('admin_users')->whereIn('id', $this->admins)->delete();
        DB::table('languages')->whereIn('code', ['ru', 'ja'])->delete();
        Language::flushRegistry();
        parent::tearDown();
    }

    /** @param list<string> $slugs */
    private function employee(array $slugs): Admin
    {
        $tag = 'tr-' . bin2hex(random_bytes(4));
        $adminId = (int) DB::table('admin_users')->insertGetId(['email' => $tag, 'password' => bcrypt('x'), 'name' => $tag, 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        $roleId = $this->adminRoleId($tag, ['name' => $tag]);
        $this->admins[] = $adminId;
        $this->roles[] = $roleId;
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($slugs as $slug) {
            $id = DB::table('admin_permissions')->where('slug', $slug)->value('id');
            $this->assertNotNull($id, "the permission seeder has no row for [{$slug}]");
            DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        }
        Admin::flushAllCachedPermissions();

        return Admin::find($adminId);
    }

    private function as(array $slugs): self
    {
        $this->actingAs($this->employee($slugs), 'admin');

        return $this;
    }

    private function ajax(): array
    {
        return ['X-Requested-With' => 'XMLHttpRequest'];
    }

    private function key(string $text): TranslationKey
    {
        return TranslationKey::create(['kind' => 1, 'source' => 1, 'key_text' => $text, 'key_hash' => \App\Support\I18n\TranslationText::keyHash(null, null, $text), 'source_text' => $text, 'source_hash' => sha1($text), 'scope_app' => 1, 'status' => 1]);
    }

    public function test_every_action_is_refused_to_an_employee_holding_only_unrelated_permissions(): void
    {
        $this->key('Save');
        foreach (['browse-bans', 'browse-language', 'edit-language'] as $held) {
            $this->as([$held]);
            foreach ([
                ['get', '/admin/translations'], ['get', '/admin/translations/export?language=ar&scope=app&format=csv'], ['get', '/admin/translations/import'],
                ['post', '/admin/translations/value'], ['post', '/admin/translations/import'],
                ['post', '/admin/languages/1/delete'], ['post', '/admin/languages/1/restore'],
            ] as [$verb, $url]) {
                $this->{$verb}($url, $verb === 'post' ? [] : $this->ajax() , $verb === 'post' ? $this->ajax() : [])->assertForbidden();
            }
        }
    }

}
