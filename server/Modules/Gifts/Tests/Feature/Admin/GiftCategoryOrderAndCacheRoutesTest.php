<?php

namespace Modules\Gifts\Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Tests\Concerns\ProvisionsAdminRbac;

/**
 * The two ajax routes of the gift categories screen that no test reached: POST admin/gift-categories/sort-update (the drag order) and
 * POST admin/gift-categories/clear-cache. The read side is the plain key `gift_categories:api`; both must drop it, and the order must land in the table.
 */
class GiftCategoryOrderAndCacheRoutesTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private const AJAX = ['X-Requested-With' => 'XMLHttpRequest'];

    protected function setUp(): void
    {
        parent::setUp();
        \App\Models\AppFeature::query()->updateOrCreate(['slug' => 'gifts'], ['status' => 1, 'name' => 'gifts']);
        Cache::forget('app_feature_status_gifts');
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'qa-gcat-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA-GCAT', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        $permissionId = DB::table('admin_permissions')->insertGetId([
            'name' => 'All permission ' . uniqid(), 'slug' => '*-' . uniqid(), 'http_method' => '', 'http_path' => '*',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_permissions')->insert(['role_id' => $this->adminRoleId('administrator'), 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(Admin::find($adminId), 'admin');
    }

    private function category(string $title, int $sort): int
    {
        return (int) DB::table('gift_categories')->insertGetId([
            'title' => json_encode(['en' => $title]), 'type' => 'normal', 'sort' => $sort, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function sortOf(int $id): int
    {
        return (int) DB::table('gift_categories')->where('id', $id)->value('sort');
    }

    public function test_sort_update_writes_the_order_and_drops_the_api_cache(): void
    {
        $a = $this->category('QA-order-a', 1);
        $b = $this->category('QA-order-b', 2);
        Cache::put('gift_categories:api', ['stale'], 600);

        $this->post('/admin/gift-categories/sort-update', ['_sort' => [['id' => $b, 'sort' => 1], ['id' => $a, 'sort' => 2]]], self::AJAX)
            ->assertOk()->assertJson(['status' => true]);

        $this->assertSame([2, 1], [$this->sortOf($a), $this->sortOf($b)]);
        $this->assertFalse(Cache::has('gift_categories:api'), 'the app catalogue is read again with the new order');
    }

    public function test_sort_update_without_data_changes_nothing_and_says_so(): void
    {
        $a = $this->category('QA-order-none', 5);
        Cache::put('gift_categories:api', ['kept'], 600);

        $this->post('/admin/gift-categories/sort-update', [], self::AJAX)->assertOk()->assertJson(['status' => false]);

        $this->assertSame(5, $this->sortOf($a));
        $this->assertTrue(Cache::has('gift_categories:api'), 'a refused save does not touch the cache');
    }

    public function test_clear_cache_drops_the_api_key_only(): void
    {
        Cache::put('gift_categories:api', ['stale'], 600);
        Cache::put('qa_gift_cat_other_key', 'stays', 600);

        $this->post('/admin/gift-categories/clear-cache', [], self::AJAX)->assertOk()->assertJson(['status' => true]);

        $this->assertFalse(Cache::has('gift_categories:api'));
        $this->assertSame('stays', Cache::get('qa_gift_cat_other_key'));
    }
}
