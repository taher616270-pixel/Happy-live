<?php

namespace Modules\Gifts\Tests\Feature\Regression;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;

/**
 * app/Admin/Controllers/OctaneGridSortableController::sort() (routed at
 * POST admin/_grid-sortable_, routes/web.php:219) used to take the target
 * Eloquent class straight from client input:
 *
 *     $modelClass = $request->get('_model');
 *     $tempModel  = new $modelClass;
 *     ...
 *
 * Worse than "reorders a resource you are not permissioned for" (the
 * original framing of this guard): new $modelClass builds ANY class in the
 * project by a name the client chose, before any permission check ran at
 * all - an object-instantiation primitive, not merely an authorization gap.
 *
 * Fixed with an explicit, server-built allow-list
 * (OctaneGridSortableController::SORTABLE_MODEL_PERMISSIONS): the class
 * string is checked against it BEFORE new ever runs, and only then is the
 * caller's edit-permission_name ability checked - the same ability
 * MainController requires for an ordinary save on that screen.
 *
 * Three things this test proves, each independently:
 *  1. A model outside the allow-list is rejected, whatever permission the
 *     caller holds (object-injection vector closed).
 *  2. A model inside the allow-list is rejected for a caller without the
 *     matching edit- permission (the original authorization gap, closed).
 *  3. The identical request succeeds for a caller who DOES hold that
 *     permission, and the reorder actually takes effect - the fix must not
 *     break the legitimate drag-and-drop feature it now gates.
 */
class AdamGridSortableArbitraryModelWriteTest extends \Tests\TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    public function test_an_employee_with_no_gift_permission_is_rejected(): void
    {
        [$giftAId, $giftBId] = $this->seedTwoGifts();

        $lowPrivId = $this->makeEmployee('adam-sortable-nogift', ['edit-users']);

        $response = $this->actingAs(Admin::find($lowPrivId), 'admin')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->post('/admin/_grid-sortable_', [
                '_model' => \Modules\Gifts\Entities\Gift::class,
                '_sort'  => [
                    ['key' => $giftBId],
                    ['key' => $giftAId],
                ],
            ]);

        $response->assertForbidden();

        $this->assertSame(
            1,
            DB::table('gifts')->where('id', $giftAId)->value('sort'),
            'gifts.sort changed even though the actor holds no gift permission at all.'
        );
        $this->assertSame(2, DB::table('gifts')->where('id', $giftBId)->value('sort'));
    }

    public function test_a_model_outside_the_allow_list_is_rejected_regardless_of_permission(): void
    {
        $adminId = $this->makePlatformAdmin('adam-sortable-super');

        $response = $this->actingAs(Admin::find($adminId), 'admin')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->post('/admin/_grid-sortable_', [
                '_model' => \App\Models\User::class,
                '_sort'  => [['key' => 1]],
            ]);

        $response->assertForbidden();
    }

    public function test_a_caller_who_actually_holds_edit_gift_can_still_reorder_gifts(): void
    {
        [$giftAId, $giftBId] = $this->seedTwoGifts();

        $editorId = $this->makeEmployee('adam-sortable-editor', ['edit-gift']);

        $response = $this->actingAs(Admin::find($editorId), 'admin')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->post('/admin/_grid-sortable_', [
                '_model' => \Modules\Gifts\Entities\Gift::class,
                '_sort'  => [
                    ['key' => $giftBId],
                    ['key' => $giftAId],
                ],
            ]);

        $response->assertOk();

        $body = json_decode((string) $response->getContent(), true);
        $this->assertTrue(
            $body['status'] ?? false,
            'A caller holding edit-gift was refused a drag-and-drop reorder on Gift.'
        );

        $this->assertSame(2, DB::table('gifts')->where('id', $giftAId)->value('sort'));
        $this->assertSame(1, DB::table('gifts')->where('id', $giftBId)->value('sort'));
    }

    /**
     * #516: on a store that cannot tag (file/database - both documented in
     * INSTALL.md) the old Cache::tags() flush threw, the controller answered
     * status:false and the catalog cache was never invalidated. The reorder must
     * persist, answer status:true, and the catalog the API serves must follow.
     */
    public function test_reorder_persists_and_invalidates_the_catalog_on_a_store_that_cannot_tag(): void
    {
        $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'meow_516_' . uniqid();
        config(['cache.stores.t516_file' => ['driver' => 'file', 'path' => $dir], 'cache.default' => 't516_file']);
        \Illuminate\Support\Facades\Cache::forgetDriver('t516_file');
        $this->assertFalse(\App\Support\TaggedCache::supportsTags());

        [$giftAId, $giftBId] = $this->seedTwoGifts();
        DB::table('gifts')->whereIn('id', [$giftAId, $giftBId])->update(['enable' => 1]);

        $order = fn () => app(\Modules\Gifts\Repositories\GiftRepository::class)->getByCategory(null, null)
            ->pluck('id')->filter(fn ($id) => in_array($id, [$giftAId, $giftBId]))->values()->all();

        $this->assertSame([$giftAId, $giftBId], $order(), 'precondition: A before B (and now cached)');

        $editorId = $this->makeEmployee('adam-516-editor', ['edit-gift']);
        $response = $this->actingAs(Admin::find($editorId), 'admin')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->post('/admin/_grid-sortable_', [
                '_model' => \Modules\Gifts\Entities\Gift::class,
                '_sort'  => [['key' => $giftBId], ['key' => $giftAId]],
            ]);

        $response->assertOk();
        $this->assertTrue(json_decode((string) $response->getContent(), true)['status'] ?? false, 'sort answered status:false on a non-tagging store');
        $this->assertSame(2, (int) DB::table('gifts')->where('id', $giftAId)->value('sort'));
        $this->assertSame(1, (int) DB::table('gifts')->where('id', $giftBId)->value('sort'));
        $this->assertSame([$giftBId, $giftAId], $order(), 'catalog cache was not invalidated by the reorder');

        \Illuminate\Support\Facades\Cache::store('t516_file')->flush();
        @rmdir($dir);
    }
    /** @return array{0:int,1:int} [giftAId, giftBId], sort 1 and 2 respectively */
    private function seedTwoGifts(): array
    {
        $giftAId = DB::table('gifts')->insertGetId([
            'name' => 'ADAM-SORT-A', 'e_name' => 'ADAM-SORT-A', 'type' => 1,
            'price' => 1, 'sort' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $giftBId = DB::table('gifts')->insertGetId([
            'name' => 'ADAM-SORT-B', 'e_name' => 'ADAM-SORT-B', 'type' => 1,
            'price' => 1, 'sort' => 2, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$giftAId, $giftBId];
    }

    private function makeEmployee(string $tag, array $permissionSlugs): int
    {
        $suffix = uniqid();

        $adminId = DB::table('admin_users')->insertGetId([
            'email'   => $tag . '-' . $suffix,
            'password'   => bcrypt('x'),
            'name'       => 'Adam-' . $tag,
            'type'       => 'employee',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $roleId = $this->adminRoleId($tag . '-' . $suffix, ['name' => 'Adam ' . $tag]);

        DB::table('admin_role_users')->insert([
            'role_id'    => $roleId,
            'user_id'    => $adminId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ($permissionSlugs as $slug) {
            DB::table('admin_role_permissions')->insert([
                'role_id'       => $roleId,
                'permission_id' => $this->reusePermissionId($slug),
                'created_at'    => now(),
                'updated_at'    => now(),
            ]);
        }

        return (int) $adminId;
    }

    private function makePlatformAdmin(string $tag): int
    {
        $suffix = uniqid();

        $adminId = DB::table('admin_users')->insertGetId([
            'email'   => $tag . '-' . $suffix,
            'password'   => bcrypt('x'),
            'name'       => 'Adam-' . $tag,
            'type'       => 'employee',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $roleId = $this->adminRoleId('administrator');

        DB::table('admin_role_users')->insert([
            'role_id'    => $roleId,
            'user_id'    => $adminId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $permissionId = DB::table('admin_permissions')->insertGetId([
            'name'        => 'All permission ' . $suffix,
            'slug'        => 'wildcard-' . $suffix,
            'http_method' => '',
            'http_path'   => 'placeholder',
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);

        DB::table('admin_permissions')->where('id', $permissionId)->update([
            'slug'      => '*-' . $suffix,
            'http_path' => '*',
        ]);

        DB::table('admin_role_permissions')->insert([
            'role_id'       => $roleId,
            'permission_id' => $permissionId,
            'created_at'    => now(),
            'updated_at'    => now(),
        ]);

        return (int) $adminId;
    }

    private function reusePermissionId(string $slug): int
    {
        $existing = DB::table('admin_permissions')->where('slug', $slug)->value('id');

        if ($existing) {
            return (int) $existing;
        }

        return (int) DB::table('admin_permissions')->insertGetId([
            'name'        => $slug,
            'slug'        => $slug,
            'http_method' => '',
            'http_path'   => '',
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);
    }
}
