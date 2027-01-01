<?php

declare(strict_types=1);

namespace Modules\Vip\Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Vip\Tests\Support\RequiresTheStore;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/** GET admin/gift-ovip: the picture and the title of the product a VIP level carries for a privilege type (the dialog of the level's profile page). */
final class VipGiftOvipLookupTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;
    use RequiresTheStore;

    private function admin(): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email' => 'qa-giftovip-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);

        return Admin::findOrFail($id);
    }

    public function test_it_answers_the_picture_and_title_of_the_product_the_level_carries_for_the_type(): void
    {
        $level = random_int(150, 250);
        DB::table('wares')->insert([
            'name' => 'qa-giftovip', 'title' => 'QA frame', 'show_img' => 'qa/giftovip.png', 'enable' => 1, 'level' => $level, 'exp' => 0, 'type' => 4,
            'get_type' => 4, 'is_active_for_vip' => 1, 'price' => 1, 'expire' => 30, 'num' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $json = $this->actingAs($this->admin(), 'admin')->getJson("/admin/gift-ovip?level={$level}&type=4")->assertOk()->json();

        $this->assertSame('QA frame', $json['title']);
        $this->assertStringContainsString('qa/giftovip.png', (string) $json['image_url']);
    }

    public function test_a_level_with_no_product_for_the_type_answers_404(): void
    {
        $level = random_int(150, 250);

        $this->actingAs($this->admin(), 'admin')->getJson("/admin/gift-ovip?level={$level}&type=4")
            ->assertStatus(404)->assertJson(['error' => 'No gift found for the specified level and type']);
    }
}
