<?php

namespace Modules\Wallet\Tests\Feature\Admin;

use App\Models\Admin;
use Encore\Admin\Form;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\Admin\Support\CoinBalanceFormField;
use Tests\TestCase;

/**
 * The coin balance readout of the shared-users form is shown by a declared permission, not by the admin account number. The field only displays
 * the balance (disabled, and `coin_balance` is ignored on save); corrections go through the Users Setting screen's ledger delta.
 */
class CoinBalanceFormFieldPermissionTest extends TestCase
{
    use DatabaseTransactions;

    /** a panel account holding exactly these permissions; $number = the account number it must have (1 and 2 are the ones the old rule looked at) */
    private function adminWith(array $permissions, ?int $number = null): Admin
    {
        $tag = 'qa-bal-' . uniqid();
        $row = ['email' => $tag, 'password' => bcrypt('x'), 'name' => $tag, 'type' => 'employee', 'updated_at' => now()];
        if ($number !== null && DB::table('admin_users')->where('id', $number)->exists()) {
            // the account that already has that number loses every role and permission, inside this test's transaction
            DB::table('admin_users')->where('id', $number)->update($row);
            DB::table('admin_role_users')->where('user_id', $number)->delete();
            DB::table('admin_user_permissions')->where('user_id', $number)->delete();
            $adminId = $number;
        } else {
            $adminId = DB::table('admin_users')->insertGetId($row + ($number !== null ? ['id' => $number] : []) + ['created_at' => now()]);
        }
        $roleId = DB::table('admin_roles')->insertGetId(['name' => $tag, 'slug' => $tag, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($permissions as $slug) {
            $id = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?: DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'http_method' => '', 'http_path' => '', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        }

        return Admin::findOrFail($adminId);
    }

    /** @return array{0:Form,1:\ArrayObject} the form and what the field was asked to be */
    private function formMock(bool $editing = false): array
    {
        $seen = new \ArrayObject(['number' => 0, 'disabled' => false, 'ignored' => [], 'hidden' => 0]);
        $field = \Mockery::mock()->shouldIgnoreMissing()->asUndefined();
        $field->shouldReceive('default')->andReturnSelf();
        $field->shouldReceive('disable')->andReturnUsing(function () use ($seen, $field) {
            $seen['disabled'] = true;

            return $field;
        });
        $field->shouldReceive('value')->andReturnSelf();
        $form = \Mockery::mock(Form::class);
        $form->shouldReceive('isEditing')->andReturn($editing);
        $form->shouldReceive('number')->andReturnUsing(function () use ($seen, $field) {
            $seen['number']++;

            return $field;
        });
        $form->shouldReceive('ignore')->andReturnUsing(function ($c) use ($seen) {
            $seen['ignored'][] = $c;
        });
        $form->shouldReceive('hidden')->andReturnUsing(function () use ($seen, $field) {
            $seen['hidden']++;

            return $field;
        });

        return [$form, $seen];
    }

    public function test_account_number_one_without_the_permission_does_not_get_the_readout(): void
    {
        $this->actingAs($this->adminWith([], 1), 'admin');
        [$form, $seen] = $this->formMock();

        CoinBalanceFormField::apply($form, 'shared-users');

        $this->assertSame(0, $seen['number'], 'account number 1 is not a permission');
    }

    public function test_account_number_two_without_the_permission_does_not_get_the_readout(): void
    {
        $this->actingAs($this->adminWith(['browse-user-setting'], 2), 'admin');
        [$form, $seen] = $this->formMock();

        CoinBalanceFormField::apply($form, 'shared-users');

        $this->assertSame(0, $seen['number']);
    }

    public function test_any_account_holding_the_permission_gets_the_readout_as_a_disabled_field(): void
    {
        $this->actingAs($this->adminWith([CoinBalanceFormField::VIEW_PERMISSION]), 'admin');
        [$form, $seen] = $this->formMock();

        CoinBalanceFormField::apply($form, 'shared-users');

        $this->assertSame(1, $seen['number']);
        $this->assertTrue($seen['disabled'], 'a readout, never an input');
    }

    public function test_the_readout_belongs_to_the_shared_users_screen_only(): void
    {
        $this->actingAs($this->adminWith([CoinBalanceFormField::VIEW_PERMISSION]), 'admin');
        [$form, $seen] = $this->formMock();

        CoinBalanceFormField::apply($form, 'users');

        $this->assertSame(0, $seen['number']);
    }

    public function test_the_permission_is_declared_by_the_wallet(): void
    {
        $manifest = json_decode((string) file_get_contents(base_path('Modules/Wallet/feature.json')), true);
        $keys = array_column($manifest['slots']['panel_permissions'], 'key');

        $this->assertContains(CoinBalanceFormField::VIEW_PERMISSION, $keys);
        $this->assertStringNotContainsString('== 1', (string) file_get_contents(base_path('Modules/Wallet/Admin/Support/CoinBalanceFormField.php')));
    }
}
