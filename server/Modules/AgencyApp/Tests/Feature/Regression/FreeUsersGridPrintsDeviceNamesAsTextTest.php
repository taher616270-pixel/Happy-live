<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * voice-room/meow-live-backend#115, second round. Stored values an app user
 * controls (their name, a chat message) reached the admin panel as markup
 * through paths the first sweep did not model: array helpers, AJAX HTML, modal
 * widgets and built-in column displayers.
 *
 * The permission rows are asserted, never created.
 */
class FreeUsersGridPrintsDeviceNamesAsTextTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private const PAYLOAD = '<img src=x onerror=document.title=115>';

    private function user(string $name, ?string $device = null): int
    {
        return (int) DB::table('users')->insertGetId([
            'name' => $name, 'uid' => '7' . random_int(10000000, 99999999),
            'device_token' => $device,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** The same-device modal is rendered inline for every row on page load. */
    public function test_the_free_users_grid_prints_same_device_names_as_text(): void
    {
        $device = 'dev-' . uniqid();
        $this->user('plain-fu', $device);
        $this->user(self::PAYLOAD, $device);
        $actor = $this->employeeHolding(['browse-free-users']);
        $res = $this->actingAs($actor, 'admin')->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get('/admin/free-users?per_page=100');
        $html = $res->getContent();
        $this->assertStringContainsString('document.title=115', $html);
        $this->assertNoElementRunsThePayload($html, 'free-users modal: raw name inline');
    }

    /**
     * Parsed, not pattern-matched: an escaped payload inside an alt="" still
     * contains the text "<img ... onerror=", only a real attribute can run.
     */
    private function assertNoElementRunsThePayload(string $html, string $message): void
    {
        $dom = new \DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8"?>' . $html);
        libxml_clear_errors();

        foreach ((new \DOMXPath($dom))->query('//*[@onerror]') as $node) {
            $this->assertStringNotContainsString('document.title=115', $node->getAttribute('onerror'), $message);
        }
    }

    private function employeeHolding(array $slugs): Admin
    {
        $suffix = uniqid();
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'karim-115b-' . $suffix, 'password' => bcrypt('x'), 'name' => 'Karim ' . $suffix,
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('karim-115b-' . $suffix);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($slugs as $slug) {
            $pid = DB::table('admin_permissions')->where('slug', $slug)->value('id');
            $this->assertNotNull($pid, "{$slug} missing");
            DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $pid, 'created_at' => now(), 'updated_at' => now()]);
        }
        return Admin::find($adminId);
    }
}
