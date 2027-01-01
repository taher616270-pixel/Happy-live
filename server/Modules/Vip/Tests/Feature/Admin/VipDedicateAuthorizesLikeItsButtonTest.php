<?php

declare(strict_types=1);

namespace Modules\Vip\Tests\Feature\Admin;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Modules\Vip\Admin\Actions\VipDedicateAction;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * voice-room/meow-live-backend#579, the VIP half (moved here from the old gift-dedicate test). The dedicate action asked for `create-gift-VIP`, a slug
 * PermissionTypeSeeder never declares (the screen is `except create`), while the button is shown for `gift-switch-gift-VIP`: every role but `*` saw the
 * button and got "Permission denied".
 *
 * The actor holds slugs taken FROM the database, never slugs the test invents (a test that inserts the slug it grants stays green where the gate has no
 * row). The request goes through the real /admin/_handle_action_ executor, as a role that is not `*`, and carries `user_id` (the form's field).
 */
final class VipDedicateAuthorizesLikeItsButtonTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();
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

    private function press(Admin $actor, array $payload): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($actor, 'admin')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->post('/admin/_handle_action_', array_merge(['_action' => str_replace(chr(92), '_', VipDedicateAction::class)], $payload));
    }

    private function level(int $level): int
    {
        return (int) DB::table('o_vips')->insertGetId([
            'level' => $level, 'name' => 'i579', 'img' => 'q.png', 'price' => 1, 'expire' => 30,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_a_role_with_the_vip_button_slug_can_dedicate_a_vip(): void
    {
        $actor = $this->actorHolding('browse-gift-VIP', 'gift-switch-gift-VIP');
        $user = User::factory()->create(['is_logout' => 0, 'notification_id' => null]);
        $vip = $this->level(91);

        $response = $this->press($actor, ['id' => $vip, 'days' => 5, 'user_uid' => (string) $user->uid]);

        $this->assertSame('success', $response->json('toastr.type'), json_encode($response->json('toastr')));
        $this->assertSame(1, DB::table('users_vips')->where('user_id', $user->id)->where('vip_id', $vip)->count());
    }

    public function test_browse_alone_cannot_dedicate_a_vip(): void
    {
        // 'edit-wares-vips': one ordinary write slug of the VIP, past the view-only gate, nothing more
        $actor = $this->actorHolding('browse-gift-VIP', 'edit-wares-vips');
        $user = User::factory()->create(['is_logout' => 0, 'notification_id' => null]);
        $vip = $this->level(92);

        $response = $this->press($actor, ['id' => $vip, 'days' => 5, 'user_uid' => (string) $user->uid]);

        $this->assertSame('error', $response->json('toastr.type'));
        $this->assertSame(0, DB::table('users_vips')->where('user_id', $user->id)->count(), 'a role that cannot see the button granted a VIP');
    }
}
