<?php

namespace Modules\Mall\Tests\Feature\Rbac;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Modules\Mall\Admin\Actions\WareDedicateAction;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The store's dedicate action is gated by the store's own slugs (moved from the badges tests, 11-06). Every actor holds slugs taken
 * from the database, never slugs the test invents, and the request goes through the real /admin/_handle_action_ executor.
 */
class StoreSlugDedicatesFramesTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;
    use \Modules\Mall\Tests\Support\RequiresFeatures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireFeatures('Mall');
        Http::fake(['*' => Http::response(['name' => 'x'], 200)]);
    }

    private function actorHolding(string ...$slugs): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'i579_' . uniqid(), 'password' => bcrypt('x'), 'name' => 'issue 579',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);

        foreach ($slugs as $slug) {
            $permissionId = DB::table('admin_permissions')->where('slug', $slug)->value('id');
            $this->assertNotNull($permissionId, "{$slug} has no admin_permissions row: no role editor can hand it out");
            DB::table('admin_user_permissions')->insert([
                'user_id' => $id, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        Admin::flushAllCachedPermissions();

        return Admin::findOrFail($id);
    }

    private function press(Admin $actor, string $action, array $payload): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($actor, 'admin')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->post('/admin/_handle_action_', array_merge(['_action' => str_replace(chr(92), '_', $action)], $payload));
    }

    private function recipient(): User
    {
        $user = User::factory()->create(['is_logout' => 0, 'notification_id' => null]);
        $user->forceFill(['uid' => $user->id])->save();

        return $user->fresh();
    }

    private function ware(int $type): int
    {
        return (int) DB::table('wares')->insertGetId([
            'name' => 'i579 ware ' . uniqid(), 'type' => $type, 'get_type' => 4, 'price' => 100, 'expire' => 30,
            'img2' => 'qa/x.png', 'value' => (string) random_int(1000000, 9999999),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_the_store_slug_still_dedicates_frames_and_profile_frames(): void
    {
        $actor = $this->actorHolding('browse-gift-from-the-store', 'create-gift-from-the-store');
        $user = $this->recipient();

        foreach ([4, 28] as $type) {
            $ware = $this->ware($type);
            $response = $this->press($actor, WareDedicateAction::class, ['id' => $ware, 'days' => 5, 'user_uid' => (string) \App\Support\Identity\UserNumber::of($user)]);

            $this->assertSame('success', $response->json('toastr.type'), "type {$type}: " . json_encode($response->json('toastr')));
            $this->assertSame(1, DB::table('packs')->where('user_id', $user->id)->where('target_id', $ware)->count());
        }
    }
}
