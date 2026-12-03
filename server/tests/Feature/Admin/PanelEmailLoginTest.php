<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The platform's own panel accounts sign in with an e-mail and a password: the address is kept in lower case, is unique, and one answer
 * serves every failure (an unknown address, a wrong password, a portal account), so the form never says which addresses exist.
 */
final class PanelEmailLoginTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private const PASSWORD = 'correct-horse-9';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Admin::flushAllCachedPermissions();
    }

    private function account(string $email, string $type = 'employee'): int
    {
        return (int) DB::table('admin_users')->insertGetId([
            'email' => $email . '-u' . uniqid(), 'email' => mb_strtolower($email), 'password' => Hash::make(self::PASSWORD), 'name' => 'Staff', 'type' => $type,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_the_right_email_and_password_sign_in(): void
    {
        $id = $this->account('staff@example.test');

        $this->post('/admin/login', ['email' => 'staff@example.test', 'password' => self::PASSWORD])->assertSessionHasNoErrors();

        $this->assertSame($id, (int) Auth::guard('admin')->id());
    }

    public function test_the_email_in_capital_letters_signs_in_the_same_account(): void
    {
        $id = $this->account('staff@example.test');

        $this->post('/admin/login', ['email' => '  Staff@Example.TEST ', 'password' => self::PASSWORD])->assertSessionHasNoErrors();

        $this->assertSame($id, (int) Auth::guard('admin')->id());
    }

    public function test_every_failure_has_one_answer_and_no_session(): void
    {
        $this->account('staff@example.test');
        $this->account('agent@example.test', 'agency');

        $answers = [];
        foreach ([
            ['staff@example.test', 'wrong-password-1'],
            ['nobody@example.test', self::PASSWORD],
            ['agent@example.test', self::PASSWORD],
        ] as [$email, $password]) {
            $response = $this->post('/admin/login', ['email' => $email, 'password' => $password]);
            $response->assertSessionHasErrors('email');
            $answers[] = session('errors')->get('email');
            $this->assertNull(Auth::guard('admin')->id());
        }

        $this->assertSame($answers[0], $answers[1]);
        $this->assertSame($answers[0], $answers[2]);
    }

    public function test_the_old_login_name_field_no_longer_signs_anybody_in(): void
    {
        $this->account('staff@example.test');
        $email = 'staff@example.test';

        $this->post('/admin/login', ['username' => $email, 'password' => self::PASSWORD])->assertSessionHasErrors('email');

        $this->assertNull(Auth::guard('admin')->id());
    }

    public function test_guessing_a_password_is_stopped_after_five_wrong_tries(): void
    {
        $this->account('staff@example.test');

        $last = null;
        foreach (range(1, 8) as $i) {
            $last = $this->post('/admin/login', ['email' => 'staff@example.test', 'password' => 'wrong-' . $i . '-password']);
        }

        $last->assertStatus(429);
        // the right password is refused too while the limit holds: the bucket is the address, not the password
        $this->post('/admin/login', ['email' => 'staff@example.test', 'password' => self::PASSWORD])->assertStatus(429);
        $this->assertNull(Auth::guard('admin')->id());
    }

    public function test_an_address_is_stored_in_lower_case_and_is_the_accounts_login_name(): void
    {
        $admin = Admin::query()->create(['email' => 'Mixed.Case@Example.TEST', 'password' => Hash::make(self::PASSWORD), 'name' => 'Mixed', 'type' => 'employee']);

        $this->assertSame('mixed.case@example.test', DB::table('admin_users')->where('id', $admin->id)->value('email'));
        $this->assertSame('mixed.case@example.test', DB::table('admin_users')->where('id', $admin->id)->value('email'));
    }

    public function test_an_address_cannot_belong_to_two_accounts(): void
    {
        $this->account('staff@example.test');

        $this->expectException(\Illuminate\Database\QueryException::class);
        $this->account('STAFF@example.test');
    }

    public function test_the_edit_form_leaves_the_password_alone_when_its_boxes_stay_empty(): void
    {
        $adminId = $this->account('boss@example.test');
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator', ['name' => 'Administrator']), 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();
        $staffId = $this->account('staff@example.test');
        $before = DB::table('admin_users')->where('id', $staffId)->value('password');

        $this->actingAs(Admin::query()->findOrFail($adminId), 'admin');

        $page = $this->get('/admin/auth/users/' . $staffId . '/edit');
        $page->assertOk();
        $html = $page->getContent();
        $this->assertStringNotContainsString($before, $html, 'the stored hash never reaches the page');
        $this->assertStringNotContainsString('••••', $html, 'the boxes open empty, not as dots');
        $this->assertStringContainsString('staff@example.test', $html);

        $this->put('/admin/auth/users/' . $staffId, [
            'email' => 'Staff@example.test', 'name' => 'Renamed', 'password' => '', 'password_confirmation' => '',
        ]);

        $this->assertSame($before, DB::table('admin_users')->where('id', $staffId)->value('password'));
        $this->assertSame('Renamed', DB::table('admin_users')->where('id', $staffId)->value('name'));
    }
}
