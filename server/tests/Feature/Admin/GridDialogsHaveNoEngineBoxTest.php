<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Admin\Grid\KitDialogs;
use App\Models\Admin;
use Encore\Admin\Grid;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The dialogs of the users list and of the bans list reach the page through KitDialogs, not through `$grid->header()`: the engine wraps what that returns in an
 * AdminLTE `box-header with-border clearfix` (an empty strip under the toolbar), the panel's table has no such part.
 */
final class GridDialogsHaveNoEngineBoxTest extends TestCase
{
    use ProvisionsAdminRbac, DatabaseTransactions;

    private function administrator(): Admin
    {
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-gd-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'name' => 'QA',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();

        return Admin::findOrFail($id);
    }

    public function test_the_users_list_draws_its_add_user_dialog_with_no_engine_box(): void
    {
        $html = $this->actingAs($this->administrator(), 'admin')->get('/admin/users')->assertOk()->getContent();

        $this->assertStringContainsString('id="add-user-modal"', $html, 'the dialog is still on the page');
        $this->assertStringNotContainsString('box-header with-border', $html);
    }

    public function test_the_bans_list_draws_its_two_dialogs_with_no_engine_box(): void
    {
        $html = $this->actingAs($this->administrator(), 'admin')->get('/admin/bans')->assertOk()->getContent();

        $this->assertStringContainsString('id="ban-text"', $html);
        $this->assertStringContainsString('id="ban-lift"', $html);
        $this->assertStringNotContainsString('box-header with-border', $html);
    }

    public function test_the_dialogs_of_a_grid_are_kept_per_grid_and_added_in_the_order_they_come(): void
    {
        $a = new Grid(new \App\Models\Ban());
        $b = new Grid(new \App\Models\Ban());

        $this->assertSame('', KitDialogs::get($a));
        KitDialogs::set($a, '<i>one</i>');
        KitDialogs::set($a, '<i>two</i>');
        KitDialogs::set($b, '<i>other</i>');

        $this->assertSame('<i>one</i><i>two</i>', KitDialogs::get($a));
        $this->assertSame('<i>other</i>', KitDialogs::get($b));
    }
}
