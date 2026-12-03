<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/** The type column of the charge values grid reads in the panel language, not the raw English words. */
final class ChargeValueTypeColumnIsArabicTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private function adminHtml(string $path): string
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'qa-cvar-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        $permissionId = DB::table('admin_permissions')->insertGetId([
            'name' => 'All permission ' . uniqid(), 'slug' => '*-' . uniqid(), 'http_method' => '', 'http_path' => '*', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_permissions')->insert(['role_id' => $this->adminRoleId('administrator'), 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();

        return (string) $this->actingAs(Admin::find($adminId), 'admin')->get($path)->assertOk()->getContent();
    }

    public function test_the_type_column_shows_arabic_names_for_a_coin_and_an_old_silver_row(): void
    {
        DB::table('charge_values')->insert([
            ['usd' => 7, 'value' => 70, 'type' => 0, 'created_at' => now(), 'updated_at' => now()],
            ['usd' => 8, 'value' => 80, 'type' => 1, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $html = $this->adminHtml('/admin/charge_values?locale=ar');

        $this->assertStringContainsString('العملة الفضية', $html);
        $this->assertStringContainsString('كوينز', $html);
        $this->assertStringNotContainsString('>silver coin<', $html);
        $this->assertStringNotContainsString('>coin<', $html);
    }

    public function test_the_two_words_exist_in_arabic_and_english_files(): void
    {
        foreach (['ar', 'en'] as $lang) {
            $file = json_decode((string) file_get_contents(base_path("Modules/PaymentGateways/Resources/lang/{$lang}.json")), true);
            foreach (['coin', 'silver coin', 'to'] as $key) {
                $this->assertArrayHasKey($key, $file, "{$lang}.json lacks '{$key}'");
            }
        }
    }
}
