<?php

namespace Modules\Gifts\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use App\Models\Admin;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AdamGridSortableArbitraryClassGuardTest extends RegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['gifts', 'admin_users', 'admin_roles', 'admin_role_users', 'admin_permissions', 'admin_role_permissions'] as $t) {
            if (! Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in the test DB.");
            }
        }
    }

    public function test_a_writer_without_edit_gift_cannot_reorder_gifts(): void
    {
        $giftId = $this->insertGift(1);

        $adminId = $this->loginAsWriterWithout('edit-gift');

        $response = $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->post('/admin/_grid-sortable_', [
                '_model' => \Modules\Gifts\Entities\Gift::class,
                '_sort' => [['key' => $giftId]],
            ]);

        $this->assertNotSame(200, $response->getStatusCode());
        $this->assertSame(1, (int) DB::table('gifts')->where('id', $giftId)->value('sort'));
    }

    public function test_a_writer_holding_edit_gift_can_still_reorder(): void
    {
        $giftIdA = $this->insertGift(1);
        $giftIdB = $this->insertGift(2);

        $this->loginAsWriterWith('edit-gift');

        $response = $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->post('/admin/_grid-sortable_', [
                '_model' => \Modules\Gifts\Entities\Gift::class,
                '_sort' => [['key' => $giftIdB], ['key' => $giftIdA]],
            ]);

        $response->assertOk();
        $this->assertSame(1, (int) DB::table('gifts')->where('id', $giftIdB)->value('sort'));
        $this->assertSame(2, (int) DB::table('gifts')->where('id', $giftIdA)->value('sort'));
    }

    public function test_an_unlisted_class_is_refused_before_it_is_ever_instantiated(): void
    {
        $this->loginAsWriterWith('edit-users');

        $response = $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->post('/admin/_grid-sortable_', [
                '_model' => \App\Models\Admin::class,
                '_sort' => [['key' => 1]],
            ]);

        $this->assertSame(403, $response->getStatusCode(), 'A class outside the sortable whitelist must never reach new $modelClass.');
    }

    private function insertGift(int $sort): int
    {
        return (int) DB::table('gifts')->insertGetId([
            'name' => 'QA-GSC-' . uniqid(),
            'e_name' => 'QA-GSC-EN-' . uniqid(),
            'type' => 1,
            'price' => 10,
            'img' => 'qa-gsc.png',
            'sort' => $sort,
            'enable' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function loginAsWriterWithout(string $unrelatedToThisSlug): int
    {
        return $this->loginAsWriterWith('some-other-write-permission-' . uniqid());
    }

    private function loginAsWriterWith(string $slug): int
    {
        $suffix = uniqid();

        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'qa-gsc-' . $suffix,
            'password' => bcrypt('x'),
            'name' => 'QA-GSC',
            'type' => 'employee',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $roleId = $this->adminRoleId('qa-gsc-role-' . $suffix, ['name' => 'QA GSC']);

        DB::table('admin_role_users')->insert([
            'role_id' => $roleId,
            'user_id' => $adminId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('admin_role_permissions')->insert([
            'role_id' => $roleId,
            'permission_id' => $this->permissionId($slug),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs(Admin::find($adminId), 'admin');

        return $adminId;
    }

    private function permissionId(string $slug): int
    {
        $existing = DB::table('admin_permissions')->where('slug', $slug)->value('id');

        if ($existing) {
            return (int) $existing;
        }

        return (int) DB::table('admin_permissions')->insertGetId([
            'name' => $slug,
            'slug' => $slug,
            'http_method' => '',
            'http_path' => '',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
