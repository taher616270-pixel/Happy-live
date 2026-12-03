<?php

namespace Modules\Wallet\Tests\Feature;

use App\Models\Admin;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * P1 (Youssef): POST admin/wallet/withdrawals/{id}/approve and /reject settled a money request for ANY panel account, whatever
 * its permissions. Both verbs now need the explicit slug `edit-user-withdrawal`; an account holding only an unrelated slug gets
 * 403 and the request stays pending.
 */
class WithdrawalSettleNeedsPermissionTest extends RegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
    }

    /** @param  array<int, string>|string|null  $slugs  null = platform administrator */
    private function actAsAdminWith(array|string|null $slugs): void
    {
        $adminId = (int) DB::table('admin_users')->insertGetId([
            'email' => 'wd-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'WD', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $slugs = $slugs === null ? null : (array) $slugs;
        $roleSlug = $slugs === null ? 'administrator' : 'wd-role-' . uniqid();
        $roleId = $this->adminRoleId($roleSlug);
        foreach ($slugs ?? [] as $slug) {
            $permId = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?: DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'http_method' => '', 'http_path' => '', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permId]);
        }
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(Admin::find($adminId), 'admin');
        Auth::shouldUse('admin');
    }

    private function pending(): int
    {
        $user = $this->makeUser(['coin_balance' => 0]);

        return (int) DB::table('user_withdrawals')->insertGetId([
            'user_id' => $user->id, 'amount' => 10, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function rowStatus(int $id): string
    {
        return (string) DB::table('user_withdrawals')->where('id', $id)->value('status');
    }

    private function settle(int $id, string $verb)
    {
        return $this->postJson('/admin/wallet/withdrawals/' . $id . '/' . $verb, ['_token' => csrf_token()]);
    }

    public static function verbs(): array
    {
        return [['approve'], ['reject']];
    }

    /** @dataProvider verbs */
    public function test_an_account_with_only_an_unrelated_permission_gets_403_and_the_request_stays_pending(string $verb): void
    {
        $this->actAsAdminWith('edit-banner');
        $id = $this->pending();

        $this->settle($id, $verb)->assertStatus(403);

        $this->assertSame('pending', $this->rowStatus($id));
    }

    /** @dataProvider verbs */
    public function test_browse_of_the_screen_is_not_enough_to_settle(string $verb): void
    {
        $this->actAsAdminWith(['browse-user-withdrawal', 'edit-banner']);
        $id = $this->pending();

        $this->settle($id, $verb)->assertStatus(403);

        $this->assertSame('pending', $this->rowStatus($id));
    }

    /** @dataProvider verbs */
    public function test_the_edit_slug_lets_it_through(string $verb): void
    {
        $this->actAsAdminWith('edit-user-withdrawal');
        $id = $this->pending();

        $this->assertNotSame(403, $this->settle($id, $verb)->getStatusCode());
    }

    /** @dataProvider verbs */
    public function test_the_super_admin_lets_it_through(string $verb): void
    {
        $this->actAsAdminWith(null);
        $id = $this->pending();

        $this->assertNotSame(403, $this->settle($id, $verb)->getStatusCode());
    }
}
