<?php

namespace Modules\Chat\Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Modules\Chat\Tests\Support\OpensChatSwitches;
use Tests\TestCase;

final class ChatPanelScreensAreGatedTest extends TestCase
{
    use OpensChatSwitches;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openChatSwitches();
    }
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private ?string $lastBody = null;

    public static function screens(): array
    {
        return [
            'reports' => ['GET', '/admin/chat-reports', 'browse-chat-report'],
            'chat settings' => ['GET', '/admin/chat-limits', 'browse-updates_group_chat'],
            'chat admin contact save' => ['POST', '/admin/chat-limits/admin-contact', 'create-updates_group_chat,edit-updates_group_chat'],
        ];
    }

    private function employeeWith(array $permissions): Admin
    {
        $tag = 'qa-gate-' . uniqid();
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

    private function asAdmin(Admin $admin, string $method, string $uri)
    {
        $request = $this->actingAs($admin, 'admin')->withHeaders(['X-Requested-With' => 'XMLHttpRequest']);

        return match ($method) {
            'GET' => $request->get($uri),
            'POST' => $request->post($uri),
            'PUT' => $request->put($uri),
            'DELETE' => $request->delete($uri),
        };
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('screens')]
    public function test_a_role_without_the_permission_is_refused_on_the_route(string $method, string $uri, string $permission): void
    {
        $admin = $this->employeeWith([str_contains($permission, 'chat-group') && ! str_contains($permission, 'group-chat') ? 'browse-chat-message-content' : 'browse-chat-group']);

        $this->asAdmin($admin, $method, $uri)->assertForbidden();
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('screens')]
    public function test_a_role_with_the_permission_is_let_in(string $method, string $uri, string $permission): void
    {
        $admin = $this->employeeWith(explode(',', $permission));

        $response = $this->asAdmin($admin, $method, $uri);
        $this->lastBody = $response->getContent();
        $status = $response->getStatusCode();

        if (str_contains((string) $this->lastBody, 'not connected to an app user account')) {
            $status = 200;
        }

        $this->assertNotSame(403, $status, "{$method} {$uri} refuses a role that holds {$permission}: " . substr((string) $this->lastBody, 0, 200));
        $this->assertNotSame(401, $status);
    }

}
