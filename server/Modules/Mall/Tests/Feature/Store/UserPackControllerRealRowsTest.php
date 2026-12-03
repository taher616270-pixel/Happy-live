<?php

namespace Modules\Mall\Tests\Feature\Store;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * #1283 (U4): the panel's two pack writes of a user profile (POST /admin/delete-pack/{id}, POST /admin/pack/free) on REAL rows, through the
 * routes. The same test is run on the build where UserController holds them and on the one where the store's UserPackController does:
 * the gate (403 before anything is read or written), the 404, the soft delete and the day arithmetic must be identical.
 */
class UserPackControllerRealRowsTest extends TestCase
{
    use ProvisionsAdminRbac, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->fail('needs the MySQL schema');
        }
        Cache::flush();
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
    }

    private function employeeWith(array $slugs): Admin
    {
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-u4-pack-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA u4 pack',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleSlug = 'qa-u4-pack-' . uniqid();
        $roleId = $this->adminRoleId($roleSlug, ['name' => $roleSlug]);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($slugs as $slug) {
            $permissionId = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?: DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->updateOrInsert(['role_id' => $roleId, 'permission_id' => $permissionId], ['created_at' => now(), 'updated_at' => now()]);
        }
        Admin::flushAllCachedPermissions();

        return Admin::findOrFail($id);
    }

    private function pack(array $x = []): int
    {
        $userId = (int) DB::table('users')->insertGetId([
            'name' => 'QA-u4-pack', 'uid' => (string) random_int(10000000, 99999999), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $wareId = (int) DB::table('wares')->insertGetId([
            'name' => 'u4-ware-' . uniqid(), 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => 5, 'get_type' => 4, 'price' => 1,
            'expire' => 30, 'num' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return (int) DB::table('packs')->insertGetId($x + [
            'user_id' => $userId, 'type' => 5, 'get_type' => 4, 'target_id' => $wareId, 'num' => 1, 'days' => 7, 'expire' => time() + 86400 * 10,
            'is_used' => 0, 'using' => 0, 'use_num' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function hit(Admin $actor, string $uri, array $body = [])
    {
        return $this->actingAs($actor, 'admin')->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])->post($uri, $body);
    }

    public function test_an_unrelated_grant_is_refused_and_the_pack_is_untouched(): void
    {
        $pack = $this->pack();
        $row = DB::table('packs')->where('id', $pack)->first();

        $this->hit($this->employeeWith(['edit-rooms']), '/admin/delete-pack/' . $pack)->assertStatus(403);
        $this->hit($this->employeeWith(['edit-rooms']), '/admin/pack/free', ['id' => $pack, 'type' => 0, 'days' => 3])->assertStatus(403);
        $this->hit($this->employeeWith(['edit-users']), '/admin/pack/free', ['id' => $pack, 'type' => 0, 'days' => 3])->assertStatus(403);

        $this->assertEquals($row, DB::table('packs')->where('id', $pack)->first());
    }

    public function test_the_users_screen_grant_deletes_the_pack_softly_and_a_missing_pack_is_404(): void
    {
        $pack = $this->pack();
        $actor = $this->employeeWith(['edit-users']);

        $this->assertSame(404, $this->hit($actor, '/admin/delete-pack/999999999')->getStatusCode());
        $this->assertNotSame(403, $this->hit($actor, '/admin/delete-pack/' . $pack)->getStatusCode());

        $this->assertNotNull(DB::table('packs')->where('id', $pack)->value('deleted_at'), 'the row is soft deleted, not erased');
    }

    public function test_the_platform_administrator_adds_and_takes_days_and_a_bad_request_changes_nothing(): void
    {
        $pack = $this->pack(['expire' => time() + 86400 * 10]);
        $admin = $this->employeeWith(['*']);
        $before = (int) DB::table('packs')->where('id', $pack)->value('expire');

        $this->hit($admin, '/admin/pack/free', ['id' => $pack, 'type' => 0, 'days' => 5]);
        $raised = (int) DB::table('packs')->where('id', $pack)->value('expire');
        $this->assertEqualsWithDelta($before + 5 * 86400, $raised, 2, 'type 0 adds days');

        $this->hit($admin, '/admin/pack/free', ['id' => $pack, 'type' => 1, 'days' => 2]);
        $this->assertEqualsWithDelta($raised - 2 * 86400, (int) DB::table('packs')->where('id', $pack)->value('expire'), 2, 'type 1 takes days');

        $kept = (int) DB::table('packs')->where('id', $pack)->value('expire');
        $this->hit($admin, '/admin/pack/free', ['id' => $pack, 'type' => 2, 'days' => 2])->assertStatus(422);
        $this->hit($admin, '/admin/pack/free', ['id' => 999999999, 'type' => 0, 'days' => 2])->assertStatus(422);
        $this->hit($admin, '/admin/pack/free', ['id' => $pack, 'type' => 1, 'days' => 100000]);
        $this->assertSame($kept, (int) DB::table('packs')->where('id', $pack)->value('expire'), 'taking more than the pack holds is refused (\Modules\Mall\Support\PackDuration::adjust), never turned into a permanent pack');
    }

    public function test_the_platform_administrator_may_also_delete_a_pack(): void
    {
        $pack = $this->pack();

        $this->assertNotSame(403, $this->hit($this->employeeWith(['*']), '/admin/delete-pack/' . $pack)->getStatusCode());

        $this->assertNotNull(DB::table('packs')->where('id', $pack)->value('deleted_at'));
    }

    public function test_the_packs_tab_data_is_what_the_users_screen_drew_before(): void
    {
        $userId = (int) DB::table('users')->insertGetId([
            'name' => 'QA-u4-tab', 'uid' => (string) random_int(10000000, 99999999), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $ware = fn (int $type) => (int) DB::table('wares')->insertGetId([
            'name' => 'u4-tab-' . uniqid(), 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => $type, 'get_type' => 4, 'price' => 1,
            'expire' => 30, 'num' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $pack = fn (int $type, int $wareId, array $x = []) => DB::table('packs')->insertGetId($x + [
            'user_id' => $userId, 'type' => $type, 'get_type' => 4, 'target_id' => $wareId, 'num' => 1, 'days' => 7, 'expire' => time() + 86400,
            'is_used' => 0, 'using' => 0, 'use_num' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $pack(4, $ware(4));
        $pack(4, $ware(4), ['is_used' => 1]);
        $pack(5, $ware(5));
        $pack(6, $ware(6), ['deleted_at' => now()]);
        $pack(9, 999999999);

        $user = \App\Models\User::findOrFail($userId);
        $data = \App\Admin\Support\ProfileTabData::load('packs', $user, \Illuminate\Http\Request::create('/admin/users/' . $userId));

        $this->assertSame(2, $data['packs']->total(), 'the default type (4) only');
        $this->assertSame(1, (int) $data['packs']->items()[0]->is_used, 'the worn one on top');
        $held = collect(\Modules\Mall\Support\WareTypes::PACK_USER)->filter(fn ($_, $type) => in_array($type, [4, 5], true));
        $this->assertSame($held->keys()->all(), $data['types']->keys()->all(), 'a deleted pack and one whose ware is gone do not list their type');
        $this->assertSame($held->keys()->first(), $data['currentType']);
    }
}
