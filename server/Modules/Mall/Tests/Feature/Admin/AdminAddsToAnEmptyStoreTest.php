<?php

namespace Modules\Mall\Tests\Feature\Admin;

use App\Facades\CustomNotification;
use App\Http\Middleware\CheckLatestToken;
use App\Http\Middleware\UpdateLastSeen;
use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Owner 2026-11-05: the store arrives empty and the admin adds the products. On an empty `wares` the products screen opens (every kind's tab),
 * the add form saves a product with its picture, and the app's list shows it with that picture.
 */
class AdminAddsToAnEmptyStoreTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;
    use \Modules\Mall\Tests\Support\OpensTheWallet;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Http::fake(['*' => Http::response([], 200)]);
        CustomNotification::spy();
        $this->openTheWallet();
        $this->withoutMiddleware([CheckLatestToken::class, UpdateLastSeen::class]);
        DB::table('app_features')->updateOrInsert(['slug' => 'mall'], ['status' => 1]);
        \App\Support\FeatureSwitch::flush();
        DB::table('wares')->delete();
    }

    private function admin(): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'empty-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QAEMPTY',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);

        return Admin::find($id);
    }

    public function test_the_products_screen_opens_empty_and_a_product_added_there_reaches_the_app_with_its_picture(): void
    {
        Storage::fake('admin');
        $admin = $this->admin();
        $this->assertSame(0, DB::table('wares')->count());

        $this->actingAs($admin, 'admin')->get('/admin/wares')->assertOk();
        $this->actingAs($admin, 'admin')->get('/admin/wares?type=5')->assertOk();
        $this->actingAs($admin, 'admin')->get('/admin/wares/create?type=5')->assertOk();

        $name = 'QA-EMPTY-' . uniqid();
        $this->actingAs($admin, 'admin')->post('/admin/wares', [
            'name' => $name, 'type' => 5, 'get_type' => 4, 'price' => 10, 'expire' => 7, 'enable' => 'on',
            'show_img' => UploadedFile::fake()->image('p.png', 10, 10),
        ]);
        $row = DB::table('wares')->where('name', $name)->first();
        $this->assertNotNull($row, 'the form saved the product');
        $this->assertNotEmpty($row->show_img, 'with its picture');

        Sanctum::actingAs(\App\Models\User::factory()->create());
        $list = $this->getJson('/api/mall/wares?type=5')->assertOk()->json('data');
        $this->assertCount(1, $list);
        $this->assertSame((int) $row->id, (int) $list[0]['id']);
        $this->assertNotEmpty($list[0]['show_img'] ?? $list[0]['image'] ?? null, 'the app gets the picture: ' . json_encode($list[0]));
    }
}
